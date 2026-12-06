<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailTemplate;
use App\Support\EmailTemplates;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailTemplateController extends Controller
{
    public function index(): Response
    {
        $changed = EmailTemplate::query()->pluck('key')->all();

        return Inertia::render('admin/emails/Index', [
            'templates' => collect(EmailTemplates::all())->map(fn (array $template, string $key) => [
                'key' => $key,
                'group' => $template['group'],
                'label' => $template['label'],
                'subject' => $template['subject'],
                'is_changed' => in_array($key, $changed, true),
            ])->values(),
        ]);
    }

    public function edit(string $template): Response
    {
        $default = $this->template($template);
        $saved = EmailTemplate::query()->find($template);

        return Inertia::render('admin/emails/Edit', [
            'template' => [
                'key' => $template,
                'label' => $default['label'],
                'subject' => $saved->subject ?? $default['subject'],
                'body' => $saved->body ?? $default['body'],
                'is_changed' => $saved !== null,
            ],
            'default' => ['subject' => $default['subject'], 'body' => $default['body']],
            'placeholders' => $default['placeholders'],
        ]);
    }

    public function update(Request $request, string $template): RedirectResponse
    {
        $this->template($template);
        $known = function (string $attribute, mixed $value, Closure $fail) use ($template): void {
            $unknown = EmailTemplates::unknown($template, (string) $value);
            if ($unknown !== []) {
                $fail(__('This email does not know :names.', ['names' => implode(', ', array_map(fn (string $name) => '{'.$name.'}', $unknown))]));
            }
        };
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:200', $known],
            'body' => ['required', 'string', 'max:5000', $known],
        ]);

        EmailTemplate::query()->updateOrCreate(['key' => $template], $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Email saved.')]);

        return to_route('admin.emails.edit', $template);
    }

    /** Back to the words from the code. */
    public function destroy(string $template): RedirectResponse
    {
        $this->template($template);
        EmailTemplate::query()->whereKey($template)->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('The original email is back.')]);

        return to_route('admin.emails.edit', $template);
    }

    /** @return array{group: string, label: string, subject: string, body: string, placeholders: array<string, string>} */
    private function template(string $key): array
    {
        return EmailTemplates::all()[$key] ?? abort(404);
    }
}
