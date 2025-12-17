<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApplicationResource;
use App\Models\Application;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ApplicationController extends Controller
{
    /**
     * Display a listing of applications with optional plan type filter.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'plan_type' => ['nullable', 'string', 'in:nbn,opticomm,mobile'],
        ]);

        $query = Application::query()
            ->with(['customer', 'plan'])
            ->oldest();

        if ($request->filled('plan_type')) {
            $query->whereHas('plan', function ($q) use ($request) {
                $q->where('type', $request->plan_type);
            });
        }

        $applications = $query->paginate(15);

        return ApplicationResource::collection($applications);
    }
}
