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
        return self::named(getCityName($lat, $lng));
    }

    /** The area with this name, however Google spells it («المحله» is «المحلة», «أولى القاهرة الجديدة» is «القاهرة الجديدة»). */
    public static function named($city): ?self
    {
        $key = self::nameKey($city);
        if ($key === '') return null;
        return self::orderBy('id')->get()->first(fn ($area) => self::nameKey($area->title_ar) === $key || self::nameKey($area->title_en) === $key);
    }

    /** A place name without the leading «قسم», «مركز», «مدينة», «حي» or «أول», «ثان»... */
    public static function plainName($name): string
    {
        $name = trim(preg_replace('/[\s،,.]+/u', ' ', (string) $name));
        return preg_replace('/^(?:(?:قسم|مركز|مدينة|مدينه|حي|حى|أول|اول|أولى|اولى|أولي|اولي|ثان|ثاني|ثانى|ثالث|تالت|رابع) )+/u', '', $name);
    }

    private static function nameKey($name): string
    {
        $key = str_replace(['أ', 'إ', 'آ', 'ى', 'ة', 'ـ'], ['ا', 'ا', 'ا', 'ي', 'ه', ''], mb_strtolower(self::plainName($name)));
        $key = str_replace(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9), preg_replace('/\p{Mn}+/u', '', $key));
        $key = trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $key));
        return preg_replace('/^(?:al|el) | city$/', '', $key);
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
