<?php

namespace App\Http\Controllers;

use App\Services\PublicProfilePresentationService;
use App\Services\PublicProfileSearchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicGalleryController extends Controller
{
    public function __construct(
        private PublicProfileSearchService $search,
        private PublicProfilePresentationService $presentation,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $filters = $this->filtersFromRequest($request);
        $profiles = $this->search->gallery($filters);

        // B11: an out-of-range ?page= must not render a blank list; clamp to
        // the last valid page instead. Non-numeric and negative pages already
        // fall back to page 1 via the paginator.
        if ($profiles->lastPage() > 1 && $profiles->currentPage() > $profiles->lastPage()) {
            return redirect()->route(
                'gallery.index',
                array_filter($filters) + ['page' => $profiles->lastPage()],
            );
        }

        return view('public.gallery', [
            'profiles' => $profiles,
            'presentation' => $this->presentation,
            'q' => '',
            'filters' => $filters,
            'districts' => $this->search->districtOptions(),
            'states' => $this->search->stateOptions(),
            'mode' => 'gallery',
            'nav' => 'gallery',
        ]);
    }

    /**
     * @return array{district_id: int|null, state: string|null, country: string|null}
     */
    private function filtersFromRequest(Request $request): array
    {
        $districtId = $request->integer('district_id') ?: null;
        $state = trim((string) $request->query('state', ''));
        $country = trim((string) $request->query('country', ''));

        return [
            'district_id' => $districtId,
            'state' => $state !== '' ? mb_substr($state, 0, 128) : null,
            'country' => $country !== '' ? mb_substr($country, 0, 64) : null,
        ];
    }
}
