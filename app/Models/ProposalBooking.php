<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProposalBooking extends Model
{
    protected $fillable = [
        'booking_reference',
        'proposal_id',
        'agent_id',
        'payment_mode',
        'payment_plan',
        'net_amount',
        'markup_amount',
        'gross_amount',
        'paid_amount',
        'remaining_amount',
        'travelers',
        'special_occasion',
        'contact_info',
        'status',
    ];

    protected $casts = [
        'net_amount' => 'decimal:2',
        'markup_amount' => 'decimal:2',
        'gross_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'remaining_amount' => 'decimal:2',
        'travelers' => 'array',
        'contact_info' => 'array',
    ];

    public function proposal()
    {
        return $this->belongsTo(Proposal::class);
    }

    public function agent()
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function followups()
    {
        return $this->hasMany(PaymentFollowup::class);
    }
}
