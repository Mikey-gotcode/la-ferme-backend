<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Ticket extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_id',
        'ticket_number',
        'ticket_code',
        'qr_code',        // stores raw base64 (no data: prefix)
        'group_id',         // ✅ Add new fillable columns
        'group_size',       // ✅ Add new fillable columns
        'quantity_used', // ✅ Add the new fillable column
        'price',
        'status',
        'phone_number',
        'is_paid',
        'purchased_at',
    ];

    protected $casts = [
        'is_paid' => 'boolean',
        'purchased_at' => 'datetime',
        'price' => 'decimal:2',
    ];

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function groupTickets()
{
    return $this->hasMany(Ticket::class, 'group_id', 'id');
}


    /**
     * Accessor: return a usable data URI for frontend (if stored value is raw base64 or already a data URI)
     */
    public function getQrCodeAttribute($value)
    {
        if (!$value) {
            return null;
        }

        $str = (string) $value;

        // If value already contains data: prefix, return as-is
        if (Str::startsWith($str, 'data:')) {
            return $str;
        }

        // Otherwise assume raw base64 payload and return data URI
        return 'data:image/svg+xml;base64,' . $str;
    }

    /**
     * Mutator: accept a data URI or raw base64 and store only the raw base64 payload.
     */
    public function setQrCodeAttribute($value)
    {
        if (!$value) {
            $this->attributes['qr_code'] = null;
            return;
        }

        $str = (string) $value;

        // If value is a data URI, strip prefix
        if (Str::startsWith($str, 'data:')) {
            // remove "data:*/*;base64," prefix
            $parts = explode('base64,', $str, 2);
            $raw = $parts[1] ?? $parts[0];
            $this->attributes['qr_code'] = $raw;
            return;
        }

        // If looks like raw base64, store as-is
        $this->attributes['qr_code'] = $str;
    }
}
