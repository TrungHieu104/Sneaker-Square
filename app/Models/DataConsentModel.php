<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One row per choice a visitor makes on the data collection notice: the proof
 * that tracking was agreed to, or refused, and under which wording.
 */
class DataConsentModel extends Model
{
    protected $table = 'data_consents';

    protected $primaryKey = 'consent_id';

    public $timestamps = false;

    protected $fillable = ['user_id', 'analytics', 'notice_version', 'ip', 'user_agent', 'created_at'];

    protected $casts = [
        'analytics' => 'boolean',
        'notice_version' => 'integer',
        'created_at' => 'datetime',
    ];
}
