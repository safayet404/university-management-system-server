<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Income and expenses besides student fees (salaries, rent, bills,
 * donations…). With the fees collected, they make the monthly report.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->string('type', 8);                       // income | expense
            $table->string('category', 60);
            $table->decimal('amount', 12, 2);
            $table->date('entry_date');
            $table->string('party', 120)->nullable();        // paid to / received from
            $table->string('method', 30)->nullable();        // cash, bank, bKash…
            $table->string('reference', 60)->nullable();     // voucher or cheque number
            $table->string('description', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'entry_date']);
        });

        // Existing institutions: admins and accountants keep the books
        foreach (['accounts.read', 'accounts.manage'] as $name) {
            $permission = Permission::findOrCreate($name, 'web');
            Role::whereIn('name', ['super-admin', 'admin', 'accountant'])->get()->each(fn (Role $role) => $role->givePermissionTo($permission));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
    }
};
