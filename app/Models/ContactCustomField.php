<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['contact_pool_id', 'key', 'label'])]
class ContactCustomField extends Model {}
