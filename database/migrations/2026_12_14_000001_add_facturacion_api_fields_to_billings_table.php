<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('billings', function (Blueprint $table) {
   $table->string('facturacion_api_id', 36)->nullable()->after('qr');
   $table->string('facturacion_api_numero', 30)->nullable()->after('facturacion_api_id');
   $table->string('facturacion_api_estado', 20)->nullable()->after('facturacion_api_numero');
  });
 }
 public function down(): void {
  Schema::table('billings', function (Blueprint $table) {
   $table->dropColumn(['facturacion_api_id', 'facturacion_api_numero', 'facturacion_api_estado']);
  });
 }
};