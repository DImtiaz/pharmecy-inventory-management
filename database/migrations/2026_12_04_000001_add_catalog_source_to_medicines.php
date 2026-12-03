<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dosage_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100)->comment('original name, e.g. "Tablet (Extended Release)"');
            $table->string('form', 30)->comment('mapped DosageForm enum value');
            $table->timestamps();
            $table->unique(['shop_id', 'name']);
        });

        Schema::table('medicines', function (Blueprint $table) {
            $table->string('dosage_form_name', 100)->nullable()->after('dosage_form')->comment('original dosage form name from the catalog source');
            $table->string('medicine_type', 20)->nullable()->after('dosage_form_name')->comment('allopathic|herbal');
            $table->unsignedInteger('pieces_per_pack')->nullable()->after('strips_per_box')->comment('pack size from the catalog source; no price');
            $table->string('source', 30)->nullable()->after('is_active')->comment('null = added by hand, e.g. medex_2022');
            $table->string('source_ref', 30)->nullable()->after('source');
            $table->boolean('edited_by_user')->default(false)->after('source_ref');
            $table->index('source');
        });
    }

    public function down(): void
    {
        Schema::table('medicines', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropColumn(['dosage_form_name', 'medicine_type', 'pieces_per_pack', 'source', 'source_ref', 'edited_by_user']);
        });
        Schema::dropIfExists('dosage_forms');
    }
};
