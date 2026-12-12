<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\SiteSetting;
use App\Support\EmailLayout;
use App\Support\EmailLogo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class EmailLayoutController extends Controller
{
    public function edit(Request $request, string $section): Response
    {
        return response()->view('dashboard.email-layout-builder', [
            'section' => $section,
            'settings' => EmailLayout::read()[$section],
            'links' => EmailLayout::LINKS,
            'logoChoices' => $section === 'header' ? EmailLogo::choices($request)->latest()->limit(40)->get() : collect(),
            'logoUrls' => $section === 'header' ? $this->logoUrls() : [],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, string $section): RedirectResponse
    {
        $settings = $this->validated($request, $section);
        $newPath = null;
        try {
            if ($section === 'header') {
                $image = EmailLogo::image($request, $settings);
                if ($image) {
                    $settings['logo_path'] = $newPath = EmailLogo::store($image);
                }
                if ($settings['logo'] === 'custom' && ! EmailLayout::logoUrl($settings)) {
                    throw ValidationException::withMessages(['logo' => 'Upload a logo or select a library image first.']);
                }
            }

            DB::transaction(function () use ($section, $settings, $request): void {
                SiteSetting::query()->updateOrCreate(['key' => EmailLayout::key($section)], [
                    'value' => json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'updated_by' => $request->user()->id,
                ]);
                AuditEvent::record('site.setting.changed', $request->user(), $request);
            }, 3);
        } catch (\Throwable $error) {
            if ($newPath) {
                Storage::disk('public')->delete($newPath);
            }
            throw $error;
        }

        return back()->with('status', 'Global email '. $section .' saved.');
    }

    public function reset(Request $request, string $section): RedirectResponse
    {
        DB::transaction(function () use ($request, $section): void {
            SiteSetting::query()->whereKey(EmailLayout::key($section))->delete();
            AuditEvent::record('site.setting.changed', $request->user(), $request);
        }, 3);

        return back()->with('status', 'Default email layout section restored.');
    }

    public function preview(Request $request, string $section): Response
    {
        $emailLayout = EmailLayout::read();
        $emailLogoPreview = null;
        if ($request->isMethod('post')) {
            $emailLayout[$section] = $this->validated($request, $section);
            if ($section === 'header' && ($image = EmailLogo::image($request, $emailLayout[$section]))) {
                $emailLogoPreview = 'data:'.$image['mime'].';base64,'.base64_encode($image['bytes']);
            }
        }

        return response()->view('mail.platform-email', [
            'emailLayout' => $emailLayout,
            'emailLogoPreview' => $emailLogoPreview,
            'copy' => [
                'subject' => 'Global email layout preview', 'heading' => 'Your email message',
                'body' => "Hello Sample Customer,\n\nThis sample shows the global header and footer around an individual email template. No message is sent by this preview.\n\nBest regards,\nThe ".config('app.name')." team",
                'button' => 'Open your account',
            ],
            'actionUrl' => rtrim(config('app.url'), '/').'/account',
            'unsubscribeUrl' => null,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function logoUrls(): array
    {
        $header = EmailLayout::read()['header'];
        $urls = [];
        foreach (['site_icon', 'logo_light', 'logo_dark', 'custom'] as $source) {
            $urls[$source] = EmailLayout::logoUrl([...$header, 'logo' => $source]);
        }

        return $urls;
    }

    private function validated(Request $request, string $section): array
    {
        $color = ['required', 'string', 'regex:/\A#[0-9a-fA-F]{6}\z/'];
        $rules = [
            'background' => $color, 'color' => $color, 'align' => ['required', Rule::in(['left', 'center', 'right'])],
            'padding' => ['sometimes', 'integer', 'min:12', 'max:40'],
        ];
        if ($section === 'header') {
            $rules += [
                'name' => ['required', 'string', 'max:80'],
                'tagline' => ['nullable', 'string', 'max:160'],
                'logo' => ['required', Rule::in(['none', 'logo_light', 'logo_dark', 'site_icon', 'custom'])],
                'arrangement' => ['sometimes', Rule::in(['stacked', 'inline', 'logo_only'])],
                'accent' => ['sometimes', ...$color], 'accent_enabled' => ['sometimes', 'boolean'],
                'logo_upload' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,gif', 'max:2048', 'dimensions:max_width=2000,max_height=2000'],
                'media_id' => ['nullable', 'string', 'regex:/\A[0-9]{9}\z/'],
                'publish_logo' => ['sometimes', 'boolean'],
                'logo_width' => ['required', 'integer', 'min:60', 'max:240'],
            ];
        } else {
            $rules += [
                'text' => ['nullable', 'string', 'max:600'], 'title' => ['nullable', 'string', 'max:100'],
                'link_color' => $color, 'links' => ['sometimes', 'array', 'max:4'],
                'links.*' => ['required', Rule::in(array_keys(EmailLayout::LINKS)), 'distinct'],
                'navigation_labels' => ['sometimes', 'array:home,marketplace,support,policies'],
                'navigation_labels.*' => ['nullable', 'string', 'max:40'],
                'social_links' => ['sometimes', 'array:facebook,linkedin,youtube,telegram,instagram,x'],
                'social_links.*' => ['nullable', 'string', 'max:500', function ($attribute, $value, $fail): void {
                    if (! is_string($value) || ! str_starts_with($value, 'https://') || ! EmailLayout::validLink($value)) $fail('Use an HTTPS URL without credentials.');
                }],
                'social_names' => ['sometimes', 'boolean'],
                'disclaimer' => ['nullable', 'string', 'max:1500'],
                'signoff' => ['nullable', 'string', 'max:300'],
                'custom_links' => ['sometimes', 'array', 'max:6'],
                'custom_links.*' => ['array:label,url,icon'],
                'custom_links.*.label' => ['nullable', 'string', 'max:40', 'required_with:custom_links.*.url'],
                'custom_links.*.url' => ['nullable', 'string', 'max:500', 'required_with:custom_links.*.label',
                    function ($attribute, $value, $fail): void {
                        if (! EmailLayout::validLink($value)) $fail('Use a local page path or an HTTPS URL without credentials.');
                    }],
                'custom_links.*.icon' => ['nullable', Rule::in(EmailLayout::ICONS)],
            ];
        }
        $values = $request->validate($rules);
        if ($section === 'header') {
            $values['tagline'] = $values['tagline'] ?? '';
        } else {
            $values['text'] = $values['text'] ?? '';
            $values['links'] = $values['links'] ?? [];
            $values['custom_links'] = $values['custom_links'] ?? [];
        }

        $previous = EmailLayout::read()[$section];
        if ($section === 'footer') {
            $values['title'] = $values['title'] ?? '';
            foreach (['disclaimer', 'signoff'] as $field) {
                if (array_key_exists($field, $values)) $values[$field] = $values[$field] ?? '';
            }
        }
        if ($section === 'header') {
            $values['accent_enabled'] = $request->boolean('accent_enabled');
        }

        return EmailLayout::normalize($section, array_replace($previous, $values));
    }
}
