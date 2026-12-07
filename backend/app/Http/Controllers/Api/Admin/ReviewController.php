<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReviewResource;
use App\Models\Review;
use App\Support\AdminRecordFilters;
use App\Services\ReviewService;
use App\Support\Api\ApiResponse;
use App\Support\AuditLogger;
use App\Support\TrashFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles review API requests and returns responses to the React application.
 */
class ReviewController extends Controller
{
    /**
     * Lists review records for the caller. It uses validated input, reads matching records,
     * returns the standard API response. Receives $request.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'trashed' => ['nullable', 'in:only,with'],
            'sort' => ['nullable', 'in:newest,oldest'],
        ]);
        $query = TrashFilter::apply(Review::query(), $request)
            ->with(['client', 'booking.service', 'providerProfile']);
        return ApiResponse::paginated(AdminRecordFilters::apply($query, $request)
            ->paginate(min($request->integer('per_page', 20), 50)), ReviewResource::class);
    }

    /**
     * Handles visibility for review. It uses validated input, records an audit entry, returns the
     * standard API response. Receives $request, $review, $reviews.
     */
    public function visibility(Request $request, Review $review, ReviewService $reviews): JsonResponse
    {
        $data = $request->validate([
            'is_visible' => ['required', 'boolean'],
        ]) + \App\Support\DecisionReason::read($request, \App\Support\DecisionReason::ACCOUNT, max: 500);
        $reviews->setVisibility($review, $data['is_visible']);
        AuditLogger::record($request->user(), 'review.visibility_changed', $review, $data, $request);
        return ApiResponse::ok(new ReviewResource($review->fresh(['client', 'booking.service'])), 'Review visibility updated.');
    }

    /**
     * Handles archive for review. It changes the record’s stored or archived state, records an
     * audit entry, returns the standard API response. Receives $request, $review, $reviews.
     */
    public function archive(Request $request, Review $review, ReviewService $reviews): JsonResponse
    {
        $data = \App\Support\DecisionReason::read($request, \App\Support\DecisionReason::ACCOUNT, max: 500);
        $reviews->setVisibility($review, false);
        $review->delete();
        AuditLogger::record($request->user(), 'review.archived', $review, $data, $request);
        return ApiResponse::noContent('Review archived.');
    }

    /**
     * Restores an archived review record. It changes the record’s stored or archived state,
     * records an audit entry, returns the standard API response. Receives $request, $review.
     */
    public function restore(Request $request, Review $review): JsonResponse
    {
        if (! $review->trashed()) throw DomainException::conflict('This review is not archived.');
        $review->restore();
        AuditLogger::record($request->user(), 'review.restored', $review, [], $request);
        return ApiResponse::ok(new ReviewResource($review->fresh(['client', 'booking.service'])), 'Review restored as hidden.');
    }
}
