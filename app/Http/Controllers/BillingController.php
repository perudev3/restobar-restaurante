<?php

namespace App\Http\Controllers;

use App\Models\Billing;
use App\Models\Business;
use App\Models\Client;
use App\Models\Currency;
use App\Models\DetailBilling;
use App\Models\DetailPayment;
use App\Models\IdentityDocumentType;
use App\Models\PayMode;
use App\Models\Serie;
use App\Models\TypeDocument;
use App\Models\User;
use App\Services\FacturacionApiService;
use Barryvdh\DomPDF\Facade as PDF;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Luecano\NumeroALetras\NumeroALetras;

class BillingController extends Controller
{
    public function index()
    {
        return view('admin.billings.list');
    }

    public function get()
    {
        $billings    = DB::select("CALL get_list_billings()");
        return Datatables()
            ->of($billings)
            ->addColumn('cliente', function ($billings) {
                $cliente  = $billings->nombre_cliente;
                return $cliente;
            })
            ->addColumn('documento', function ($billings) {
                $documento  = $billings->serie . '-' . $billings->correlativo;
                return $documento;
            })
            ->addColumn('fecha_de_emision', function ($billings) {
                $fecha_emision = date('d-m-Y', strtotime($billings->fecha_emision));
                return $fecha_emision;
            })
            ->addColumn('xml', function ($billings) {
                $cdr            = $billings->cdr;
                $type_document  = TypeDocument::where('id', $billings->idtipo_comprobante)->first()->codigo;
                $business       = Business::where('id', 1)->first();
                $url_api        = $business->url_api;
                $ruc            = $business->ruc;
                $name_file      = $ruc . '-' . $type_document . '-' . $billings->serie . '-' . $billings->correlativo . '.xml';
                $btn            = '';
                switch ($cdr) {
                    case '0':
                        $btn = '';
                        break;

                    case '1':
                        $btn = '<a target="_blank" href="' . ($billings->facturacion_api_id ? route('admin.facturacion_file', [$billings->id, 'xml']) : rtrim((string) $url_api, '/') . '/Xml/xml-firmados/' . $name_file) . '" class="text-center text-primary"><i class="far fa-file-code"></i></a>';
                        break;
                }
                return $btn;
            })
            ->addColumn('cdr', function ($billings) {
                $cdr            = $billings->cdr;
                $type_document  = TypeDocument::where('id', $billings->idtipo_comprobante)->first()->codigo;
                $business       = Business::where('id', 1)->first();
                $ruc            = $business->ruc;
                $url_api        = $business->url_api;
                $btn            = '';
                $name_file      = 'R-' . $ruc . '-' . $type_document . '-' . $billings->serie . '-' . $billings->correlativo . '.xml';
                switch ($cdr) {
                    case '0':
                        $btn .= '';
                        break;

                    case '1':
                        $btn .= '<a target="_blank" href="' . ($billings->facturacion_api_id ? route('admin.facturacion_file', [$billings->id, 'cdr']) : rtrim((string) $url_api, '/') . '/Cdr/' . $name_file) . '" class="text-center text-primary"><i class="fas fa-file-alt"></i></a>';
                        break;
                }
                return $btn;
            })
            ->addColumn('estado_sunat', function ($billings) {
                $cdr    = $billings->cdr;
                $btn    = '';
                switch ($cdr) {
                    case '0':
                        $btn .= '<span class="badge bg-warning text-white">Sin enviar</span>';
                        break;

                    case '1':
                        $btn .= '<span class="badge bg-success text-white">Aceptado</span>';
                        break;

                    case '2':
                        $btn .= '<span class="badge bg-danger text-white">Rechazado</span>';
                        break;
                }
                return $btn;
            })
            ->addColumn('estado_cpe', function ($billings) {
                $estado_cpe    = $billings->estado_cpe;
                $btn           = '';
                switch ($estado_cpe) {
                    case '0':
                        $btn .= '<span class="badge text-white" style="background-color: rgb(108, 117, 125);">Registrado</span>';
                        break;

                    case '1':
                        $btn .= '<span class="badge bg-success text-white">Pagado</span>';
                        break;

                    case '2':
                        $btn .= '<span class="badge bg-danger text-white">Anulado</span>';
                        break;
                }
                return $btn;
            })
            ->addColumn('acciones', function ($billings) {
                $id     = $billings->id;
                $btn    = '<div class="dropdown">
                                        <button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"><path fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12h18M3 6h18M3 18h18"/></svg></button>
                                        <div class="dropdown-menu">
                                            <a class="dropdown-item btn-send-sunat" data-id="' . $id . '" href="javascript:void(0);">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-send mr-50 menu-icon"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
                                                <span> Enviar a SUNAT</span>
                                            </a>
                                            <a class="dropdown-item btn-print" data-id="' . $id . '" href="javascript:void(0);">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-printer mr-50 menu-icon"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                                                <span> Imprimir Ticket</span>
                                            </a>
                                            <a class="dropdown-item btn-download" data-id="' . $id . '" href="javascript:void(0);">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-download mr-50 menu-icon"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                                                <span>Descargar PDF A4</span>
                                            </a>
                                            <a class="dropdown-item btn-confirm" data-id="' . $id . '" href="'. route("admin.create_nc", $id) .'">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-slash mr-50 menu-icon"><circle cx="12" cy="12" r="10"></circle><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"></line></svg>
                                                <span>Nota de Crédito</span>
                                            </a>
                                        </div>
                                    </div>';
                return $btn;
            })
            ->rawColumns(['fecha_de_emision', 'xml', 'cdr', 'documento', 'cliente', 'estado_sunat', 'estado_cpe', 'acciones'])
            ->make(true);
    }

    public function print(Request $request)
    {
        if (!$request->ajax()) {
            echo json_encode([
                'status'    => false,
                'msg'       => 'Intente de nuevo',
                'type'      => 'warning'
            ]);
            return;
        }

        $id                         = $request->input('id');
        $customPaper                = array(0, 0, 630.00, 210.00);
        $data['business']           = Business::where('id', 1)->first();
        $data['ubigeo']             = $this->get_ubigeo($data['business']->ubigeo);
        $ruc                        = $data['business']->ruc;
        $factura                    = Billing::where('id', $id)->first();
        $codigo_comprobante         = TypeDocument::where('id', $factura->idtipo_comprobante)->first()->codigo;
        $data["name"]               = $ruc . '-' . $codigo_comprobante . '-' . $factura->serie . '-' . $factura->correlativo;

        if (!file_exists(public_path('files/billings/ticket/' . $data["name"] . '.pdf'))) {
            $data['factura']            = Billing::where('id', $id)->first();
            $data['cliente']            = Client::where('id', $factura->idcliente)->first();
            $data['tipo_documento']     = IdentityDocumentType::where('id', $data['cliente']->iddoc)->first();
            $data['moneda']             = Currency::where('id', $factura->idmoneda)->first();
            $data['modo_pago']          = PayMode::where('id', $factura->modo_pago)->first();
            $data['detalle']            = DetailBilling::select(
                'detail_billings.*',
                'products.descripcion as producto',
                'products.codigo_interno as codigo_interno'
            )
                ->join('products', 'detail_billings.idproducto', '=', 'products.id')
                ->where('idfacturacion', $factura->id)
                ->get();

            $formatter                  = new NumeroALetras();
            $data['numero_letras']      = $formatter->toWords($factura->total, 2);
            $data['tipo_comprobante']   = TypeDocument::where('id', $factura->idtipo_comprobante)->first();
            $data['vendedor']           = mb_strtoupper(User::where('id', $data['factura']->idusuario)->first()->user);
            $data['payment_modes']      = DetailPayment::select('detail_payments.*', 'pay_modes.descripcion as modo_pago')
                ->join('pay_modes', 'detail_payments.idpago', 'pay_modes.id')
                ->where('idfactura', $factura->id)
                ->where('idtipo_comprobante', $factura->idtipo_comprobante)
                ->get();
            $data['count_payment']      = count($data['payment_modes']);
            $pdf                        = PDF::loadView('admin.billings.ticket_b', $data)->setPaper($customPaper, 'landscape');
            return $pdf->save(public_path('files/billings/ticket/' . $data["name"] . '.pdf'));
        }

        echo json_encode([
            'status'    => true,
            'pdf'       => $data["name"] . '.pdf'
        ]);
    }

    public function test()
    {
        $pdf    = PDF::loadView('admin.billings.test_a4')->setPaper('A4', 'portrait');
        return $pdf->stream();
    }

    public function download($id)
    {
        $data['business']           = Business::where('id', 1)->first();
        $data['ubigeo']             = $this->get_ubigeo($data['business']->ubigeo);
        $data['factura']            = Billing::where('id', $id)->first();
        $data['tipo_comprobante']   = TypeDocument::where('id', $data["factura"]->idtipo_comprobante)->first();
        $data["type_document"]      = TypeDocument::where('id', $data["factura"]["idtipo_comprobante"])->first();
        $data["client"]             = Client::where('id', $data["factura"]["idcliente"])->first();
        $data['cliente']            = Client::where('id', $data["factura"]->idcliente)->first();
        $data["name"]               = mb_strtoupper($data["client"]->dni_ruc . '-' . $data["factura"]["serie"]) . '-' . $data["factura"]["correlativo"];
        $data['tipo_documento']     = IdentityDocumentType::where('id', $data['cliente']->iddoc)->first();
        $data['moneda']             = Currency::where('id', $data["factura"]->idmoneda)->first();
        $data['modo_pago']          = PayMode::where('id', $data["factura"]->modo_pago)->first();
        $data['detalle']            = DetailBilling::select(
            'detail_billings.*',
            'products.descripcion as producto',
            'products.codigo_interno as codigo_interno',
            'units.codigo as unidad'
        )
            ->join('products', 'detail_billings.idproducto', '=', 'products.id')
            ->join('units', 'products.idunidad', '=', 'units.id')
            ->where('idfacturacion', $data["factura"]->id)
            ->get();

        $formatter                  = new NumeroALetras();
        $data['numero_letras']      = $formatter->toWords($data["factura"]->total, 2);
        $data['tipo_comprobante']   = TypeDocument::where('id', $data["factura"]->idtipo_comprobante)->first();
        $data['vendedor']           = mb_strtoupper(User::where('id', $data['factura']->idusuario)->first()->user);

        $pdf    = PDF::loadView('admin.billings.a4', $data)->setPaper('A4', 'portrait');
        return $pdf->download($data["name"] . '.pdf');
    }

    public function send(Request $request, FacturacionApiService $facturacionApi)
    {
        if (!$request->ajax()) return response()->json(['status' => false, 'msg' => 'Intente de nuevo', 'type' => 'warning']);
        return response()->json($facturacionApi->emit((int) $request->input('id')));
    }

    public function downloadApiFile(int $id, string $type, FacturacionApiService $facturacionApi)
    {
        return $facturacionApi->download(Billing::findOrFail($id), $type);
    }

    public function update_cdr_bf(Request $request)
    {
        return response()->json(['status' => true]);
    }
}
