<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SpecificationTemplateRow extends Model
{
    public $timestamps = false;

    protected $fillable = ['specification_template_id', 'group', 'label', 'position'];
}
