<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money in or out besides student fees */
class LedgerEntry extends Model
{
    use \App\Models\Concerns\BelongsToInstitution;

    public const EXPENSE_CATEGORIES = ['Salary', 'Rent', 'Electricity', 'Water', 'Gas', 'Internet & phone', 'Stationery', 'Maintenance', 'Transport', 'Exam costs', 'Events', 'Cleaning', 'Other'];
    public const INCOME_CATEGORIES  = ['Admission form', 'Donation', 'Book sale', 'Uniform sale', 'Grant', 'Other'];

    protected $fillable = ['type', 'category', 'amount', 'entry_date', 'party', 'method', 'reference', 'description', 'created_by'];

    protected $casts = ['amount' => 'decimal:2', 'entry_date' => 'date'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
