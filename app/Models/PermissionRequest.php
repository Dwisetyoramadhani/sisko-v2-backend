<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PermissionRequest extends Model
{
    protected $table = 'permission_requests';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['id'];
}
