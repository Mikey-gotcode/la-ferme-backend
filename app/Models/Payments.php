<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Payments extends Model
{
    use HasFactory;

    protected $fillable = [
        'ticket_id',
        'phone_number',
        'amount',
        'mpesa_receipt_number',
        'status',
        'checkout_request_id',
        'merchant_request_id',
        'customer_name',
        'customer_email',
        'meta',
    ];

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }
}
