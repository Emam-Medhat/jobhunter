<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployerMember extends Model
{
    protected $table = 'employer_members';
    protected $guarded = [];

    public const ROLES = ['owner' => 'Owner', 'recruiter' => 'Recruiter'];

    public function company() { return $this->belongsTo(Company::class); }
    public function user() { return $this->belongsTo(User::class); }
}
