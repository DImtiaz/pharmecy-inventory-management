<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('key', 100);
            $table->json('value')->nullable();
            $table->timestamps();
            $table->unique(['shop_id', 'key']);
        });

        Schema::create('number_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('prefix', 10);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->unique(['shop_id', 'prefix', 'year']);
        });

        Schema::create('manufacturers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->unique(['shop_id', 'name']);
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->unique(['shop_id', 'name']);
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('brand_name');
            $table->string('generic_name');
            $table->string('strength', 100)->nullable();
            $table->string('dosage_form', 30);
            $table->foreignId('manufacturer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('rack_location', 50)->nullable();
            $table->unsignedInteger('reorder_level')->default(0)->comment('in pieces');
            $table->unsignedInteger('units_per_strip')->nullable()->comment('pieces per strip');
            $table->unsignedInteger('strips_per_box')->nullable()->comment('strips per box (or pieces per box when no strip level)');
            $table->decimal('latest_mrp', 12, 2)->default(0)->comment('per piece');
            $table->boolean('prescription_required')->default(false);
            $table->boolean('controlled')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['shop_id', 'brand_name']);
            $table->index(['shop_id', 'generic_name']);
            $table->index('dosage_form');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE medicines ADD FULLTEXT medicines_search_fulltext (brand_name, generic_name)');
        }

        Schema::create('medicine_barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicine_id')->constrained()->cascadeOnDelete();
            $table->string('barcode', 64)->unique();
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('company')->nullable();
            $table->string('phone', 20)->nullable()->index();
            $table->string('address')->nullable();
            $table->decimal('opening_due', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 20);
            $table->string('address')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['shop_id', 'phone']);
        });
    }

    public function down(): void
    {
        foreach (['customers', 'suppliers', 'medicine_barcodes', 'medicines', 'categories', 'manufacturers', 'number_sequences', 'settings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
