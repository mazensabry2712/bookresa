<?php

namespace App\Http\Controllers;

use App\Notifications\PublicContactMessageNotification;
use App\Support\PlatformSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;
use Throwable;

final class PublicContactController
{
    public function show(PlatformSettings $settings): View
    {
        $email = trim((string) $settings->get('support_email', ''));

        return view('public.site', [
            'page' => 'contact',
            'supportEmail' => filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null,
        ]);
    }

    public function store(Request $request, PlatformSettings $settings): RedirectResponse
    {
        if ($request->filled('website')) {
            return to_route('contact')->with('status', __('public.contact.success'));
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'phone' => ['nullable', 'string', 'max:40'],
            'subject' => ['required', 'string', 'min:4', 'max:160'],
            'message' => ['required', 'string', 'min:20', 'max:6000'],
            'website' => ['nullable', 'string', 'max:255'],
        ]);

        $recipient = trim((string) $settings->get('support_email', ''));
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            return back()->withInput()->withErrors(['contact' => __('public.contact.unavailable')]);
        }

        try {
            Notification::route('mail', $recipient)->notify(new PublicContactMessageNotification([
                'name' => trim($data['name']),
                'email' => trim($data['email']),
                'phone' => trim((string) ($data['phone'] ?? '')),
                'subject' => trim($data['subject']),
                'message' => trim($data['message']),
            ]));
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput()->withErrors(['contact' => __('public.contact.failed')]);
        }

        return to_route('contact')->with('status', __('public.contact.success'));
    }
}
