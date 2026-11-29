<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryGroupMember extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['snapshot' => 'array', 'released_at' => 'datetime'];
    public function group() { return $this->belongsTo(DeliveryGroup::class, 'delivery_group_id'); }
}
