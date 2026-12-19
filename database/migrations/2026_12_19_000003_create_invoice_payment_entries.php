<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_payment_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamp('recorded_at')->index();
            $table->boolean('is_legacy_balance')->default(false);
        });

        DB::table('invoice_payment_entries')->insertUsing(
            ['invoice_id', 'amount', 'recorded_at', 'is_legacy_balance'],
            DB::table('invoices')->where('amount_paid', '>', 0)->where('status', '!=', 'void')
                ->select('id', 'amount_paid')->selectRaw('COALESCE(updated_at, issued_at, created_at, CURRENT_TIMESTAMP), 1')
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_payment_entries');
    }
};
