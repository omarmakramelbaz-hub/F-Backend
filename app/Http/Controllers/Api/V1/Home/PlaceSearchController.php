<?php

namespace App\Http\Controllers\Api\V1\Home;

use App\Http\Controllers\Controller;
use App\Services\App\PlaceSearch;
use Illuminate\Http\Request;

/** GET /api/places/search?q=: addresses in Egypt with their map point, for the customer app. */
class PlaceSearchController extends Controller
{
    public function index(Request $request, PlaceSearch $places)
    {
        $data = $request->validate(['q' => 'required|string|min:3|max:120']);
        $found = $places->find($data['q'], app()->getLocale() === 'en' ? 'en' : 'ar');
        if ($found === null) {
            return response()->json(['status' => 'Error', 'code' => 'search_unavailable', 'data' => []], 503);
        }

        return response()->json(['status' => 'Success', 'data' => $found])->header('Cache-Control', 'no-store');
    }
}
