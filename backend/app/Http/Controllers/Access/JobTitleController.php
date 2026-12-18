<?php

namespace App\Http\Controllers\Access;

use App\Http\Controllers\Controller;
use App\Models\JobTitle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class JobTitleController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => JobTitle::query()->withCount('staff')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $jobTitle = JobTitle::create($this->validated($request));

        return response()->json(['data' => $jobTitle], 201);
    }

    public function update(Request $request, JobTitle $jobTitle): JsonResponse
    {
        $jobTitle->update($this->validated($request, $jobTitle));

        return response()->json(['data' => $jobTitle]);
    }

    public function destroy(JobTitle $jobTitle): Response
    {
        // Soft-deleted staff still point to it (the FK is RESTRICT), so count them too.
        if ($jobTitle->staff()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['job_title' => 'This job title is still used by staff.']);
        }

        $jobTitle->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?JobTitle $jobTitle = null): array
    {
        return $request->validate([
            // citext makes this check case-insensitive: "driver" clashes with "Driver"
            'name' => ['required', 'string', 'max:100', Rule::unique(JobTitle::class, 'name')->ignore($jobTitle)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_driver' => ['sometimes', 'boolean'],
        ]);
    }
}
