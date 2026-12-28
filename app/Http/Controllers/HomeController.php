<?php

namespace App\Http\Controllers;

use App\Support\BioLimits;
use App\Support\ReservedSlugs;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Support\BioThemes;
use Hop\Bio\Support\SlugHold;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class HomeController extends Controller
{
    /**
     * Slugs reserved by system routes and services to prevent collision.
     *
     * @var array<int, string>
     */
    private const RESERVED_SLUGS = [
        'admin',
        'api',
        'b',
        'dashboard',
        'login',
        'register',
        'settings',
        'up',
        'brand',
        'report-abuse',
        'sitemap',
        'logout',
        'terms',
        'privacy',
        'about',
        'help',
        'status',
        'hop',
        'linkhop',
        'pixelhop',
        'notehop',
        'biohop',
    ];

    /**
     * Render public BioHop homepage.
     */
    public function index(): View
    {
        return view('landing', [
            'user' => Auth::user(),
            'themes' => self::galleryThemes(),
        ]);
    }

    /** Themes of the editor's picker shown in the home page gallery (the real ones, so the preview matches). @return array<string, array<string, string>> */
    private static function galleryThemes(): array
    {
        $keys = ['galaxy', 'aurora', 'midnight', 'ocean', 'sunset', 'cherry', 'lavender', 'ice', 'neon', 'cyberpunk', 'matrix', 'minimal'];
        $presets = BioThemes::picker();
        $out = [];
        foreach ($keys as $key) {
            if (isset($presets[$key]['background'])) {
                $out[$key] = array_intersect_key($presets[$key], array_flip(['name', 'background', 'text', 'bio', 'link_bg', 'link_text', 'link_border']));
            }
        }

        return $out ?: ['galaxy' => ['name' => 'Galaxy', 'background' => '#2d1b69', 'text' => '#fff', 'bio' => '#e0aaff', 'link_bg' => 'rgba(255,255,255,.15)', 'link_text' => '#fff']];
    }

    /**
     * Public endpoint to check slug availability in real time.
     */
    public function checkSlug(Request $request): JsonResponse
    {
        // The same address rule as the editor and the wizard (BioLimits::SLUG_REGEX), with a plain answer, not a 422.
        $slug = strtolower(trim(is_string($request->query('slug')) ? $request->query('slug') : ''));
        $min = BioLimits::slugMin();
        if ($slug === '' || strlen($slug) > 20 || ! preg_match(BioLimits::SLUG_REGEX, $slug)) {
            return response()->json(['slug' => $slug, 'available' => false, 'message' => BioLimits::slugFormatMessage()]);
        }
        if (strlen($slug) < $min) {
            return response()->json(['slug' => $slug, 'available' => false, 'message' => __('Use at least :min letters or numbers.', ['min' => $min])]);
        }

        if (in_array($slug, self::RESERVED_SLUGS, true) || ReservedSlugs::isReserved($slug)) {
            return response()->json([
                'slug' => $slug,
                'available' => false,
                'message' => __('This name is reserved.'),
            ]);
        }

        // A visitor who is not signed in counts as somebody else, so an address on hold is taken here.
        $taken = BioPage::where('slug', $slug)->exists() || SlugHold::until($slug, auth()->id()) !== null;

        return response()->json([
            'slug' => $slug,
            'available' => ! $taken,
            'message' => $taken ? __('This name is taken.') : __('This name is available!'),
        ]);
    }
}
