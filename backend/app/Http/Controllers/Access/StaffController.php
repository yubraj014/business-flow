<?php

namespace App\Http\Controllers\Access;

use App\Access\AccessRules;
use App\Http\Controllers\Controller;
use App\Http\Resources\StaffResource;
use App\Models\JobTitle;
use App\Models\Staff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StaffController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $staff = Staff::query()
            ->with(['jobTitle', 'user'])
            // ACC-02: ?drivers=1 lists active staff whose job title can take deliveries
            ->when($request->boolean('drivers'), fn ($query) => $query
                ->where('is_active', true)
                ->whereHas('jobTitle', fn ($title) => $title->where('is_driver', true)))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->paginate(50);

        return StaffResource::collection($staff);
    }

    public function store(Request $request): JsonResponse
    {
        // ACC-01: staff can be recorded without a login
        $staff = Staff::create($this->validated($request));

        return (new StaffResource($staff->load(['jobTitle', 'user'])))->response()->setStatusCode(201);
    }

    public function show(Staff $staff): StaffResource
    {
        return new StaffResource($staff->load(['jobTitle', 'user']));
    }

    public function update(Request $request, Staff $staff): StaffResource
    {
        $staff->update($this->validated($request));

        return new StaffResource($staff->load(['jobTitle', 'user']));
    }

    public function destroy(Request $request, Staff $staff): Response
    {
        if ($request->user()?->getAuthIdentifier() === $staff->user()->value('id')) {
            throw ValidationException::withMessages(['staff' => 'You cannot delete your own staff record.']);
        }

        $user = $staff->user()->first();

        if ($user !== null) {
            AccessRules::assertKeepsAnAdmin($user, deactivating: true); // ACC-18
        }

        DB::connection('tenant')->transaction(function () use ($staff, $user) {
            // ACC-03: their login stops working straight away
            $user?->tokens()->delete();
            // ACC-03: soft delete, so past sales still show their name
            $staff->delete();
        });

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'job_title_id' => ['nullable', 'integer', Rule::exists(JobTitle::class, 'id')],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
