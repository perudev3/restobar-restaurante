<?php
namespace App\Services;

use App\Models\Billing;
use App\Models\Client;
use App\Models\CreditNoteType;
use App\Models\Currency;
use App\Models\DebitNoteType;
use App\Models\IdentityDocumentType;
use App\Models\TypeDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class FacturacionApiService
{
    private function base(): string { return rtrim((string) config('services.facturacion_api.url'), '/'); }

    private function http()
    {
        $token = (string) config('services.facturacion_api.token');
        if ($this->base() === '' || $token === '') {
            throw new \RuntimeException('Configura FE_API_URL y FE_API_TOKEN en el .env de Restobar.');
        }
        return Http::withToken($token)->acceptJson()->asJson()->timeout((int) config('services.facturacion_api.timeout', 90));
    }

    public function emit(int $id): array
    {
        $billing = Billing::findOrFail($id);
        try {
            if ($billing->facturacion_api_id) {
                if ($billing->facturacion_api_estado !== 'error') {
                    return ['status' => false, 'msg' => 'El comprobante ya está registrado en Facturacion API: '.$billing->facturacion_api_numero, 'type' => 'warning'];
                }
                $retry = $this->http()->post($this->base().'/documents/'.rawurlencode($billing->facturacion_api_id).'/send');
                $body = $retry->json();
                if ($retry->successful() && !empty($body['data'])) return $this->persist($billing, $body['data'], $body['message'] ?? 'Reintento procesado.');
                return ['status' => false, 'msg' => $body['message'] ?? 'No se pudo reintentar el envío.', 'type' => 'error'];
            }

            $external = 'restobar-billing-'.$id;
            $lookup = $this->http()->get($this->base().'/documents', ['external_id' => $external, 'per_page' => 1]);
            $rows = $lookup->successful() ? $lookup->json('data', []) : [];
            if (is_array($rows) && isset($rows[0]['id'])) return $this->persist($billing, $rows[0], 'Comprobante recuperado de Facturacion API.');

            $row = DB::select('CALL get_bf(?)', [$id])[0] ?? null;
            if (!$row) return ['status' => false, 'msg' => 'No se encontró el comprobante.', 'type' => 'warning'];
            $type = TypeDocument::find($row->idtipo_comprobante);
            $client = Client::find($row->idcliente);
            $currency = Currency::find($row->idmoneda);
            if (!$type || !$currency) return ['status' => false, 'msg' => 'Falta configurar el tipo de comprobante o la moneda.', 'type' => 'warning'];
            $details = DB::select('CALL get_detail_bf(?)', [$id]);
            if (!$details) return ['status' => false, 'msg' => 'El comprobante no contiene productos.', 'type' => 'warning'];

            $payload = [
                'serie' => strtoupper(trim($row->serie)),
                'fecha_emision' => date('Y-m-d', strtotime($row->fecha_emision)),
                'moneda' => $currency->codigo ?: 'PEN',
                'external_id' => $external,
                'envio' => config('services.facturacion_api.send_mode', 'sync'),
                'observaciones' => $row->observaciones ?: null,
                'items' => [],
            ];
            if ($client) {
                $docType = IdentityDocumentType::find($client->iddoc);
                $payload['cliente'] = [
                    'tipo_doc' => (string) ($docType->codigo ?? '1'),
                    'num_doc' => (string) $client->dni_ruc,
                    'razon_social' => $client->nombres ?: 'CLIENTE',
                    'direccion' => $client->direccion ?: null,
                    'email' => filter_var($client->email, FILTER_VALIDATE_EMAIL) ? $client->email : null,
                ];
            }
            if ($row->fecha_vencimiento && strtotime($row->fecha_vencimiento) >= strtotime($payload['fecha_emision'])) {
                $payload['fecha_vencimiento'] = date('Y-m-d', strtotime($row->fecha_vencimiento));
            }
            foreach ($details as $item) {
                $afectacion = (string) ($item->codigo_igv ?? '10');

                $apiItem = [
                    'codigo' => (string) ($item->id ?? ''),
                    'descripcion' => (string) ($item->producto ?? 'Producto'),
                    'unidad' => substr((string) ($item->unidad ?? 'NIU'), 0, 5),
                    'cantidad' => (float) $item->cantidad,
                    'precio_unitario' => (float) $item->precio_unitario,
                    'tipo_afectacion' => $afectacion,
                ];

                // SUNAT/API solo admite porcentaje_igv para operaciones gravadas.
                // En productos exonerados o inafectos no se debe enviar 0.
                if (in_array($afectacion, ['10', '11', '12', '13', '14', '15', '16'], true)) {
                    $porcentajeIgv = (float) ($item->igv ?? 18);

                    // Evita enviar porcentajes fuera del catálogo aceptado por Facturacion API.
                    if (!in_array($porcentajeIgv, [18.0, 10.0, 8.0, 4.0], true)) {
                        $porcentajeIgv = 18.0;
                    }

                    $apiItem['porcentaje_igv'] = $porcentajeIgv;
                }

                $payload['items'][] = $apiItem;
            }

            $endpoint = match ((string) $type->codigo) {
                '01' => '/invoices', '03' => '/receipts', '07' => '/credit-notes', '08' => '/debit-notes', default => null,
            };
            if (!$endpoint) return ['status' => false, 'msg' => 'Tipo de comprobante no soportado: '.$type->codigo, 'type' => 'warning'];

            if (in_array((string) $type->codigo, ['07', '08'], true)) {
                $related = Billing::find($row->idfactura_anular);
                $relatedType = $related ? TypeDocument::find($related->idtipo_comprobante) : null;
                $reason = $type->codigo === '07'
                    ? CreditNoteType::find($row->id_tipo_nota_credito)
                    : DebitNoteType::find($row->id_tipo_nota_credito);
                if (!$related || !$relatedType || !$reason) return ['status' => false, 'msg' => 'No se encontró el documento afectado o el motivo de la nota.', 'type' => 'warning'];
                $payload['documento_afectado'] = ['tipo' => (string) $relatedType->codigo, 'numero' => strtoupper($related->serie.'-'.$related->correlativo)];
                $payload['motivo'] = ['codigo' => (string) $reason->codigo, 'descripcion' => (string) ($row->motivo ?: $reason->descripcion)];
            }

            $response = $this->http()->post($this->base().$endpoint, $payload);
            $body = $response->json();
            if (!$response->successful() || !is_array($body) || empty($body['data'])) {
                $message = $body['message'] ?? 'Facturacion API rechazó la solicitud.';
                if (!empty($body['errors'])) $message .= ' '.collect($body['errors'])->flatten()->implode(' ');
                return ['status' => false, 'msg' => $message, 'type' => 'error'];
            }
            return $this->persist($billing, $body['data'], $body['message'] ?? 'Comprobante procesado por Facturacion API.');
        } catch (Throwable $e) {
            Log::error('Facturacion API Restobar: '.$e->getMessage(), ['billing_id' => $id]);
            return ['status' => false, 'msg' => 'Error al conectar con Facturacion API: '.$e->getMessage(), 'type' => 'error'];
        }
    }

    private function persist(Billing $billing, array $doc, string $message): array
    {
        $state = (string) ($doc['estado'] ?? 'pending');
        $cdr = in_array($state, ['accepted', 'observed'], true) ? 1 : ($state === 'rejected' ? 2 : 0);
        $billing->forceFill([
            'facturacion_api_id' => $doc['id'] ?? null,
            'facturacion_api_numero' => $doc['numero'] ?? null,
            'facturacion_api_estado' => $state,
            'cdr' => $cdr,
            'errores' => $state === 'rejected' ? ($doc['sunat']['descripcion'] ?? $message) : null,
        ])->save();
        $ok = in_array($state, ['accepted', 'observed'], true);
        return ['status' => $ok, 'msg' => $message.' Estado: '.$state.'.'.(!empty($doc['numero']) ? ' Comprobante: '.$doc['numero'].'.' : ''), 'type' => $ok ? 'success' : ($state === 'rejected' ? 'error' : 'warning'), 'document' => $doc];
    }

    public function download(Billing $billing, string $type)
    {
        abort_unless(in_array($type, ['xml', 'cdr'], true), 404);
        abort_unless($billing->facturacion_api_id, 404, 'Comprobante no registrado en Facturacion API.');
        $res = $this->http()->get($this->base().'/documents/'.rawurlencode($billing->facturacion_api_id).'/'.$type);
        abort_unless($res->successful(), $res->status() ?: 502, 'No se pudo descargar el archivo desde Facturacion API.');
        return response($res->body(), 200, ['Content-Type' => $type === 'cdr' ? 'application/zip' : 'application/xml', 'Content-Disposition' => 'inline']);
    }
}