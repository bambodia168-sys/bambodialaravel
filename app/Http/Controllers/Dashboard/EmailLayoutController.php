<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\SiteSetting;
use App\Support\EmailLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class EmailLayoutController extends Controller
{
    public function edit(string $section): Response
    {
        return response()->view('dashboard.email-layout-builder', [
            'section' => $section,
            'settings' => EmailLayout::read()[$section],
            'links' => EmailLayout::LINKS,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, string $section): RedirectResponse
    {
        $settings = $this->validated($request, $section);
        DB::transaction(function () use ($section, $settings, $request): void {
            SiteSetting::query()->updateOrCreate(['key' => EmailLayout::key($section)], [
                'value' => json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'updated_by' => $request->user()->id,
            ]);
            AuditEvent::record('site.setting.changed', $request->user(), $request);
        }, 3);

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
        if ($request->isMethod('post')) {
            $emailLayout[$section] = $this->validated($request, $section);
        }

        return response()->view('mail.platform-email', [
            'emailLayout' => $emailLayout,
            'copy' => [
                'subject' => 'Global email layout preview', 'heading' => 'Your email message',
                'body' => "Hello Sample Customer,\n\nThis sample shows the global header and footer around an individual email template. No message is sent by this preview.",
                'button' => 'Open your account',
            ],
            'actionUrl' => rtrim(config('app.url'), '/').'/account',
            'unsubscribeUrl' => null,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function validated(Request $request, string $section): array
    {
        $color = ['required', 'string', 'regex:/\A#[0-9a-fA-F]{6}\z/'];
        $rules = [
            'background' => $color, 'color' => $color, 'align' => ['required', Rule::in(['left', 'center', 'right'])],
        ];
        if ($section === 'header') {
            $rules += [
                'name' => ['required', 'string', 'max:80'],
                'tagline' => ['nullable', 'string', 'max:160'],
                'logo' => ['required', Rule::in(['none', 'logo_light', 'logo_dark'])],
                'logo_width' => ['required', 'integer', 'min:60', 'max:240'],
            ];
        } else {
            $rules += [
                'text' => ['nullable', 'string', 'max:600'],
                'link_color' => $color, 'links' => ['sometimes', 'array', 'max:4'],
                'links.*' => ['required', Rule::in(array_keys(EmailLayout::LINKS)), 'distinct'],
            ];
        }
        $values = $request->validate($rules);
        if ($section === 'header') {
            $values['tagline'] = $values['tagline'] ?? '';
        } else {
            $values['text'] = $values['text'] ?? '';
            $values['links'] = $values['links'] ?? [];
        }

        return EmailLayout::normalize($section, $values);
    }
}
