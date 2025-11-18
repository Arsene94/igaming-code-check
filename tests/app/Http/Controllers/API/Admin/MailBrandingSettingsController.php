<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Services\Mail\MailTemplateSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MailBrandingSettingsController extends Controller
{
    public function __construct(private readonly MailTemplateSettings $settings)
    {
    }

    public function show(): JsonResponse
    {
        return response()->json([
            'data' => [
                'site' => $this->settings->storedSite(),
                'colors' => $this->settings->storedColors(),
                'resolved_site' => $this->settings->resolvedSite(),
                'resolved_colors' => $this->settings->resolvedColors(),
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'site' => 'nullable|array',
            'site.title' => 'nullable|string|max:255',
            'site.url' => 'nullable|url',
            'site.logo' => 'nullable|string|max:255',
            'site.logo_path' => 'nullable|string|max:255',
            'site.logo_max_height' => 'nullable|integer|min:16|max:256',
            'site.description' => 'nullable|string',
            'site.email' => 'nullable|email',
            'site.phone' => 'nullable|string|max:50',
            'site.phone_link' => 'nullable|string|max:50',
            'site.support_phone' => 'nullable|string|max:50',
            'site.support_phone_link' => 'nullable|string|max:50',
            'site.address' => 'nullable|string|max:255',
            'site.availability' => 'nullable|string|max:255',
            'site.menu_items' => 'nullable|array',
            'site.menu_items.*.label' => 'required_with:site.menu_items|string|max:100',
            'site.menu_items.*.url' => 'required_with:site.menu_items|string|max:255',
            'site.footer_links' => 'nullable|array',
            'site.footer_links.*.label' => 'required_with:site.footer_links|string|max:100',
            'site.footer_links.*.url' => 'required_with:site.footer_links|string|max:255',
            'site.social_links' => 'nullable|array',
            'site.social_links.*.label' => 'required_with:site.social_links|string|max:100',
            'site.social_links.*.url' => 'required_with:site.social_links|url',
            'site.social_links.*.image' => 'nullable|string|max:255',
            'colors' => 'nullable|array',
            'colors.berkeley' => 'nullable|string|max:20',
            'colors.jade' => 'nullable|string|max:20',
            'colors.jadeLight' => 'nullable|string|max:20',
            'colors.eefie' => 'nullable|string|max:20',
        ]);

        if (isset($data['site']['logo']) && ! isset($data['site']['logo_path'])) {
            $data['site']['logo_path'] = $data['site']['logo'];
        }

        if (isset($data['site']['logo'])) {
            unset($data['site']['logo']);
        }

        $record = $this->settings->update(
            $data['site'] ?? null,
            $data['colors'] ?? null,
        );

        return response()->json([
            'data' => [
                'site' => $record->site ?? [],
                'colors' => $record->colors ?? [],
                'resolved_site' => $this->settings->resolvedSite(),
                'resolved_colors' => $this->settings->resolvedColors(),
            ],
        ]);
    }
}
