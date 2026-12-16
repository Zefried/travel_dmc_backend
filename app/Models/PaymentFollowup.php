<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentFollowup extends Model
{
    protected $fillable = [
        'proposal_booking_id',
        'proposal_id',
        'agent_id',
        'total_amount',
        'paid_amount',
        'remaining_amount',
        'status',
        'paid_at',
        'notes',
        'history',
    ];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'remaining_amount' => 'decimal:2',
        'paid_at' => 'datetime',
        'history' => 'array',
    ];

    public function booking()
    {
        return $this->belongsTo(ProposalBooking::class, 'proposal_booking_id');
    }

    public function proposal()
    {
        return $this->belongsTo(Proposal::class);
    }

    public function agent()
    {
        return $this->belongsTo(User::class, 'agent_id');
    }
}
