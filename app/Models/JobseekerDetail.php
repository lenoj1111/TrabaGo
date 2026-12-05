<?php

namespace App\Models;

use App\Casts\SafeEncryptedArray;
use Illuminate\Database\Eloquent\Model;

class JobseekerDetail extends Model
{
    protected $table = 'jobseeker_details';
    protected $primaryKey = 'detail_id';
    public $timestamps = false;

    protected $fillable = [
        'jobseeker_id',
        'address',
        'education',
        'work_experience',
        'eligibility',
        'language_proficiency',
        'training_certificates',
    ];

    protected function casts(): array
    {
        return [
            'address' => SafeEncryptedArray::class,
            'education' => SafeEncryptedArray::class,
            'work_experience' => SafeEncryptedArray::class,
            'eligibility' => SafeEncryptedArray::class,
            'language_proficiency' => SafeEncryptedArray::class,
            'training_certificates' => SafeEncryptedArray::class,
        ];
    }

    public function jobseeker()
    {
        return $this->belongsTo(Jobseeker::class, 'jobseeker_id', 'jobseeker_id');
    }
}