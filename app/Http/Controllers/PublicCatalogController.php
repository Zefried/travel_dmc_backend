<?php

namespace App\Http\Controllers;

use App\Models\City;
use Illuminate\Http\Request;

class PublicCatalogController extends Controller
{
    /**
     * Return active cities with their state for public trip planning.
     */
    public function cities(Request $request)
    {
        $query = City::query()
            ->with('state:id,name')
            ->where('status', 'active')
            ->orderBy('name');

        if ($request->filled('q')) {
            $search = trim($request->string('q'));
            $query->where('name', 'like', "%{$search}%");
        }

        return response()->json([
            'status' => true,
            'data' => $query->get(['id', 'state_id', 'name']),
        ]);
    }
}
