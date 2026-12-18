<?php

namespace App\Models;

use App\Casts\DateTimeCast;
use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'email',
        'valid_until',
    ];

    protected $casts = [
        'valid_until' => DateTimeCast::class,
    ];

    protected static function booted(): void
    {
        static::creating(function (Invitation $invitation) {
            $invitation->token ??= Str::random(25);
            $invitation->user_id ??= auth()->id();
        });
    }
}
