<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What each institution pays the platform: its plan, the monthly price,
 * paid until when, and every payment. Past the paid date plus a few days'
 * grace, an institution with auto_suspend is locked out until it pays.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->string('plan', 60)->nullable();
            $table->decimal('monthly_fee', 10, 2)->nullable();
            $table->date('paid_until')->nullable();          // null: not billed (demo, free)
            $table->boolean('auto_suspend')->default(true);
        });

        Schema::create('institution_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->unsignedSmallInteger('months');
            $table->date('paid_on');
            $table->date('period_from');
            $table->date('period_to');
            $table->string('method', 40)->nullable();        // bKash, bank, cash…
            $table->string('note', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institution_payments');
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn(['plan', 'monthly_fee', 'paid_until', 'auto_suspend']));
    }
};
