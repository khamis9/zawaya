<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\GlobalSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The top bar's search (JSON): a few matches from each module the user can view.
 */
class GlobalSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $term = $request->query('q');

        return response()->json([
            'groups' => GlobalSearch::for($user, is_string($term) ? $term : ''),
        ]);
    }
}
