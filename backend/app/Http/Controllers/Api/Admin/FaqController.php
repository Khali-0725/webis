<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFaqRequest;
use App\Http\Requests\Admin\UpdateFaqRequest;
use App\Http\Resources\Admin\FaqResource;
use App\Models\Faq;
use App\Support\Api\ApiResponse;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles faq API requests and returns responses to the React application.
 */
class FaqController extends Controller
{
    /**
     * Lists faq records for the caller. It reads matching records, returns the standard API
     * response. Receives $request.
     */
    public function index(Request $request): JsonResponse
    {
        $this->requireSuperAdmin($request);

        return ApiResponse::ok(FaqResource::collection(Faq::query()->orderBy('sort_order')->orderBy('id')->get()));
    }

    /**
     * Creates a faq record from the submitted input. It uses validated input, saves changes
     * through the database or model layer, records an audit entry, returns the standard API
     * response. Receives $request.
     */
    public function store(StoreFaqRequest $request): JsonResponse
    {
        $faq = Faq::create($request->validated());
        AuditLogger::record($request->user(), 'faq.created', $faq, [], $request);

        return ApiResponse::created(new FaqResource($faq), 'FAQ created.');
    }

    /**
     * Applies the requested faq changes. It uses validated input, saves changes through the
     * database or model layer, records an audit entry, returns the standard API response. Receives
     * $request, $faq.
     */
    public function update(UpdateFaqRequest $request, Faq $faq): JsonResponse
    {
        $faq->update($request->validated());
        AuditLogger::record($request->user(), 'faq.updated', $faq, ['fields' => array_keys($request->validated())], $request);

        return ApiResponse::ok(new FaqResource($faq->fresh()), 'FAQ updated.');
    }

    /**
     * Removes the selected faq record according to the model’s deletion rules. It changes the
     * record’s stored or archived state, records an audit entry, returns the standard API
     * response. Receives $request, $faq.
     */
    public function destroy(Request $request, Faq $faq): JsonResponse
    {
        $this->requireSuperAdmin($request);
        $faq->delete();
        AuditLogger::record($request->user(), 'faq.deleted', $faq, [], $request);

        return ApiResponse::noContent('FAQ moved to archive.');
    }

    /**
     * Handles require super admin for faq. Receives $request.
     */
    private function requireSuperAdmin(Request $request): void
    {
        if (! $request->user()?->isSuperAdmin()) {
            throw DomainException::forbidden('Only a Super Administrator may manage FAQs.');
        }
    }
}
