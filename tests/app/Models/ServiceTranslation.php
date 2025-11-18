<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceTranslation extends Model
{
    protected $table = 'dacars_services_translations';
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = null;

    protected $fillable = ['lang_code','dacars_services_id','name','description','content'];

    public function service()
    {
        return $this->belongsTo(Service::class, 'dacars_services_id');
    }
}
