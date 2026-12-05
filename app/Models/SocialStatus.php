<?php

namespace App\Models;

use App\Casts\SafeEncrypted;
use Illuminate\Database\Eloquent\Model;

class SocialStatus extends Model
{
    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'social_status';

    /**
     * The primary key associated with the table.
     *
     * @var string
     */
    protected $primaryKey = 'status_id';

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'jobseeker_id',
        'is_4ps',
        'household_id',
        'is_ofw',
        'is_pwd',
        'pwd_type',
        'is_lgbtq',
        'is_senior_citizen',
        'is_immigrant',
        'immigrant_origin',
        'region',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_4ps' => 'boolean',
            'household_id' => SafeEncrypted::class,
            'is_ofw' => 'boolean',
            'is_pwd' => 'boolean',
            'pwd_type' => SafeEncrypted::class,
            'is_lgbtq' => 'boolean',
            'is_senior_citizen' => 'boolean',
            'is_immigrant' => 'boolean',
            'immigrant_origin' => SafeEncrypted::class,
        ];
    }

    // =============================================
    // RELATIONSHIPS
    // =============================================

    /**
     * Get the jobseeker associated with the social status.
     */
    public function jobseeker()
    {
        return $this->belongsTo(Jobseeker::class, 'jobseeker_id', 'jobseeker_id');
    }
}