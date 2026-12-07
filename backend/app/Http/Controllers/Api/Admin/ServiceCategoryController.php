<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreServiceCategoryRequest;
use App\Http\Requests\Admin\UpdateServiceCategoryRequest;
use App\Http\Resources\ServiceCategoryResource;
use App\Support\AdminRecordFilters;
use App\Support\ArchiveAccess;
use App\Models\ServiceCategory;
use App\Support\Api\ApiResponse;
use App\Support\AuditLogger;
use App\Support\TrashFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Handles service category API requests and returns responses to the React application.
 */
class ServiceCategoryController extends Controller
{
    /**
     * Lists service category records for the caller. It reads matching records, returns the
     * standard API response. Receives $request.
     */
    public function index(Request $request): JsonResponse
    {
        $categories = AdminRecordFilters::apply(TrashFilter::apply(ServiceCategory::query(), $request), $request)->get();

        return ApiResponse::ok(ServiceCategoryResource::collection($categories));
    }

    /**
     * Returns the requested service category record. It returns the standard API response.
     * Receives $category.
     */
    public function show(ServiceCategory $category): JsonResponse
    {
        ArchiveAccess::record($category);
        return ApiResponse::ok(new ServiceCategoryResource($category));
    }

    /**
     * Creates a service category record from the submitted input. It uses validated input, saves
     * changes through the database or model layer, returns the standard API response. Receives
     * $request.
     */
    public function store(StoreServiceCategoryRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['slug'] = $data['slug'] ?? Str::slug($data['name']);

        $category = ServiceCategory::create($data);

        Cache::forget('public:service-categories');

        return ApiResponse::created(new ServiceCategoryResource($category), 'Category created successfully.');
    }

    /**
     * Applies the requested service category changes. It uses validated input, saves changes
     * through the database or model layer, returns the standard API response. Receives $request,
     * $category.
     */
    public function update(UpdateServiceCategoryRequest $request, ServiceCategory $category): JsonResponse
    {
        $data = $request->validated();

        if (array_key_exists('name', $data) && ! array_key_exists('slug', $data)) {
            $data['slug'] = Str::slug($data['name']);
        }

        $category->update($data);

        Cache::forget('public:service-categories');

        return ApiResponse::ok(new ServiceCategoryResource($category), 'Category updated successfully.');
    }

    /**
     * Toggle active/inactive - the lightweight "hide from the public"
     * switch. Delete (below) is the stronger one: it removes the category
     * from every listing, including this admin one, until restored.
     */
    public function toggle(ServiceCategory $category): JsonResponse
    {
        $category->update(['is_active' => ! $category->is_active]);

        Cache::forget('public:service-categories');

        return ApiResponse::ok(new ServiceCategoryResource($category), $category->is_active
            ? 'Category activated.'
            : 'Category deactivated.');
    }

    /**
     * Soft delete only - a category with historical services attached must
     * keep resolving for those rows, so the row is never physically removed.
     */
    public function destroy(Request $request, ServiceCategory $category): JsonResponse
    {
        if ($category->services()->exists()) {
            throw DomainException::conflict('This category still has services under it. Move or delete those first, or deactivate the category instead.');
        }

        $category->delete();

        Cache::forget('public:service-categories');

        AuditLogger::record($request->user(), 'category.deleted', $category, [], $request);

        return ApiResponse::noContent('Category moved to trash.');
    }

    /**
     * Restores an archived service category record. It changes the record’s stored or archived
     * state, records an audit entry, returns the standard API response. Receives $request,
     * $category.
     */
    public function restore(Request $request, ServiceCategory $category): JsonResponse
    {
        ArchiveAccess::restore($request);
        if (! $category->trashed()) {
            throw DomainException::conflict('This category is not deleted.');
        }

        $category->restore();

        Cache::forget('public:service-categories');

        AuditLogger::record($request->user(), 'category.restored', $category, [], $request);

        return ApiResponse::ok(new ServiceCategoryResource($category->fresh()), 'Category restored.');
    }
}
