<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryGroup extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['events' => 'array', 'dissolved_at' => 'datetime'];
    public function members() { return $this->hasMany(DeliveryGroupMember::class); }
}
