<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Columns needed for Embedded Signup, phone number registration,
 * template parameter handling and per-campaign sender numbers.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Allow new connection methods (e.g. embedded_signup, coexistence).
        Schema::table('whatsapp_accounts', function (Blueprint $table) {
            $table->string('connection_method', 32)->default('manual')->change();
        });

        Schema::table('whatsapp_phone_numbers', function (Blueprint $table) {
            // Two-step verification PIN used to register the number (encrypted).
            $table->text('pin')->nullable()->after('country_code');
            $table->string('code_verification_status')->nullable()->after('pin');
            $table->string('name_status')->nullable()->after('code_verification_status');
            $table->timestamp('registered_at')->nullable()->after('name_status');
            $table->boolean('is_default')->default(false)->after('registered_at');
        });

        Schema::table('message_templates', function (Blueprint $table) {
            // Raw Meta component definitions (HEADER/BODY/FOOTER/BUTTONS).
            $table->json('components')->nullable()->after('buttons');
            $table->longText('body')->nullable()->change();
        });

        Schema::table('campaigns', function (Blueprint $table) {
            $table->foreignId('whatsapp_phone_number_id')
                ->nullable()
                ->after('message_template_id')
                ->constrained('whatsapp_phone_numbers')
                ->nullOnDelete();

            // Values for the template placeholders, e.g. ["{{contact.name}}", "SALE20"].
            $table->json('template_variables')->nullable()->after('whatsapp_phone_number_id');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('whatsapp_phone_number_id');
            $table->dropColumn('template_variables');
        });

        Schema::table('message_templates', function (Blueprint $table) {
            $table->dropColumn('components');
        });

        Schema::table('whatsapp_phone_numbers', function (Blueprint $table) {
            $table->dropColumn(['pin', 'code_verification_status', 'name_status', 'registered_at', 'is_default']);
        });
    }
};
