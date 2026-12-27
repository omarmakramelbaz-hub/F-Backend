<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Area extends Model
{
    use HasFactory;
    protected $guarded=[];

    /** The area of a map point, or null when its city is unknown: an empty name must never match the first area. */
    public static function ofPoint($lat, $lng): ?self
    {
        $city = trim((string) getCityName($lat, $lng));
        if ($city === '') return null;
        return self::where('title_ar', 'like', '%' . $city . '%')->orWhere('title_en', 'like', '%' . $city . '%')->first();
    }

    public function parent(){
      return $this->belongsTo(Area::class,'parent_id');
    }
    public function admin(){
      return $this->belongsTo(User::class,'added_by');
    }

    public function child(){
        return $this->hasMany(Area::class,'parent_id');
    }
      public function getTitleAttribute()
    {
        $lang =app()->getLocale();
        $column = "title_" . $lang;
        return $this->{$column};
    }
    
}
