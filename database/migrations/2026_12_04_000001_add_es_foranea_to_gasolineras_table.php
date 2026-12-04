<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // La gasolinera "Foránea" se identifica con una bandera y no por su nombre,
    // así se puede renombrar sin romper la asignación de órdenes foráneas.
    public function up(): void
    {
        Schema::table('gasolineras', function (Blueprint $table) {
            $table->boolean('es_foranea')->default(false)->after('requiere_qr');
        });

        DB::table('gasolineras')
            ->whereIn('nombre', ['Foránea', 'Foranea'])
            ->update(['es_foranea' => true]);
    }

    public function down(): void
    {
        Schema::table('gasolineras', function (Blueprint $table) {
            $table->dropColumn('es_foranea');
        });
    }
};
