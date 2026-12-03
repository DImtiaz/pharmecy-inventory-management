<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('medicine_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('batch_no', 64);
            $table->date('mfg_date')->nullable();
            $table->date('expiry_date')->comment('last day of expiry month');
            $table->decimal('purchase_price', 12, 2)->default(0)->comment('per piece');
            $table->decimal('mrp', 12, 2)->default(0)->comment('per piece');
            $table->integer('qty_on_hand')->default(0)->comment('cached ledger sum, pieces');
            $table->timestamps();

            $table->unique(['medicine_id', 'batch_no', 'expiry_date']);
            $table->index('expiry_date');
            $table->index(['medicine_id', 'expiry_date']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('medicine_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->integer('quantity')->comment('signed, pieces');
            $table->integer('balance_after')->comment('batch qty after this movement');
            $table->nullableMorphs('reference');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['medicine_id', 'created_at']);
            $table->index(['batch_id', 'id']);
            $table->index('type');
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('purchase_no', 30)->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('supplier_invoice_no', 64)->nullable()->index();
            $table->date('purchase_date')->index();
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->string('invoice_photo_path')->nullable();
            $table->text('note')->nullable();
            $table->string('status', 20)->default('completed')->index();
            $table->foreignId('replaces_purchase_id')->nullable()->constrained('purchases')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('medicine_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->string('batch_no', 64);
            $table->date('mfg_date')->nullable();
            $table->date('expiry_date');
            $table->string('pack_unit', 10)->comment('box|strip|piece');
            $table->unsignedInteger('pack_qty');
            $table->unsignedInteger('bonus_qty')->default(0)->comment('free pieces');
            $table->unsignedInteger('quantity')->comment('total pieces incl. bonus');
            $table->decimal('pack_price', 12, 2)->comment('purchase price per pack');
            $table->decimal('unit_cost', 12, 2)->comment('purchase price per piece');
            $table->decimal('mrp', 12, 2)->comment('per piece');
            $table->decimal('line_total', 12, 2);
            $table->timestamps();
        });

        Schema::create('purchase_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('data');
            $table->timestamps();
            $table->unique('user_id');
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 20)->default('cash');
            $table->date('paid_on')->index();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('supplier_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('return_no', 30)->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('return_date')->index();
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('supplier_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('medicine_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 12, 2);
            $table->decimal('line_total', 12, 2);
            $table->string('reason', 20)->comment('expired|damaged|wrong_item|other');
            $table->timestamps();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('invoice_no', 30)->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('sold_at')->index();
            $table->decimal('subtotal', 12, 2)->default(0)->comment('sum of line totals after line discounts');
            $table->string('bill_discount_type', 10)->nullable()->comment('percent|fixed');
            $table->decimal('bill_discount_value', 12, 2)->default(0);
            $table->decimal('discount_total', 12, 2)->default(0)->comment('line + bill discounts');
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0)->comment('money received, excluding change');
            $table->decimal('change_amount', 12, 2)->default(0);
            $table->decimal('due_amount', 12, 2)->default(0)->comment('baki');
            $table->decimal('cost_total', 12, 2)->default(0)->comment('owner only');
            $table->string('status', 20)->default('completed')->index();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('medicine_id')->constrained()->restrictOnDelete();
            $table->string('unit', 10)->comment('box|strip|piece');
            $table->unsignedInteger('unit_qty');
            $table->unsignedInteger('quantity')->comment('pieces');
            $table->decimal('mrp', 12, 2)->comment('per piece');
            $table->decimal('gross', 12, 2);
            $table->string('discount_type', 10)->nullable();
            $table->decimal('discount_value', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0)->comment('line + share of bill discount');
            $table->decimal('line_total', 12, 2);
            $table->unsignedInteger('returned_qty')->default(0);
            $table->timestamps();
        });

        Schema::create('sale_item_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('returned_qty')->default(0);
            $table->decimal('unit_cost', 12, 2)->comment('owner only');
            $table->timestamps();
        });

        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->string('method', 20)->comment('cash|bkash|nagad|card|baki');
            $table->decimal('amount', 12, 2);
            $table->string('reference', 64)->nullable();
            $table->timestamps();
            $table->index('method');
        });

        Schema::create('held_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label', 100)->nullable();
            $table->json('data');
            $table->timestamps();
        });

        Schema::create('customer_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 20)->default('cash');
            $table->date('paid_on')->index();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('customer_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('return_no', 30)->unique();
            $table->foreignId('sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('return_date')->index();
            $table->string('refund_method', 20)->comment('cash|baki_adjust');
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->decimal('cost_total', 12, 2)->default(0)->comment('owner only');
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('customer_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('medicine_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2)->comment('net per piece refunded');
            $table->decimal('line_total', 12, 2);
            $table->boolean('damaged')->default(false);
            $table->timestamps();
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('adjustment_no', 30)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30)->comment('damage|lost|count|expired_writeoff');
            $table->string('reason');
            $table->string('scope')->nullable()->comment('stock count scope, e.g. rack A1');
            $table->timestamp('adjusted_at')->index();
            $table->timestamps();
        });

        Schema::create('stock_adjustment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_adjustment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('medicine_id')->constrained()->restrictOnDelete();
            $table->integer('system_qty');
            $table->integer('counted_qty')->nullable();
            $table->integer('quantity_change');
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('sms_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $table->string('to', 20)->index();
            $table->text('message');
            $table->string('driver', 30);
            $table->string('status', 20);
            $table->nullableMorphs('related');
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'sms_logs', 'stock_adjustment_items', 'stock_adjustments', 'customer_return_items', 'customer_returns',
            'customer_payments', 'held_bills', 'sale_payments', 'sale_item_batches', 'sale_items', 'sales',
            'supplier_return_items', 'supplier_returns', 'supplier_payments', 'purchase_drafts', 'purchase_items',
            'purchases', 'stock_movements', 'batches',
        ] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
