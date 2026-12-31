<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An API key can send from one chosen number instead of the company's
     * default sender. Empty means "use the default sender".
     */
    public function up(): void
    {
        Schema::table('api_keys', function (Blueprint $table) {
            $table->foreignId('whatsapp_phone_number_id')
                ->nullable()
                ->after('allowed_ips')
                ->constrained('whatsapp_phone_numbers')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('api_keys', function (Blueprint $table) {
            $table->dropConstrainedForeignId('whatsapp_phone_number_id');
        });
    }
};
