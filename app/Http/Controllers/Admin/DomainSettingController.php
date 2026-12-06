<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Domains\AutomaticRegistrar;
use App\Services\Domains\Nameservers;
use App\Services\Domains\Registrar;
use App\Services\Domains\RegistrarException;
use App\Services\Domains\RegistrarManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DomainSettingController extends Controller
{
    public function __construct(private readonly RegistrarManager $registrars) {}

    public function edit(): Response
    {
        return Inertia::render('admin/DomainSettings', [
            'nameservers' => implode("\n", Nameservers::default()),
            'registrars' => array_values(array_map(function (Registrar $registrar): array {
                $setting = $this->registrars->setting($registrar->key());

                return [
                    'key' => $registrar->key(),
                    'name' => $registrar->name(),
                    'is_automatic' => $registrar instanceof AutomaticRegistrar,
                    'is_enabled' => $setting->is_enabled,
                    'is_sandbox' => $setting->is_sandbox,
                    'fields' => array_map(fn (array $field) => [
                        ...$field,
                        'value' => $field['type'] === 'secret' ? '' : $setting->value($field['name']),
                        'is_set' => $setting->value($field['name']) !== '',
                    ], $registrar->fields()),
                ];
            }, $this->registrars->all())),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['nameservers' => ['nullable', 'string', 'max:2000']]);
        $names = Nameservers::clean(preg_split('/\s+/', $data['nameservers'] ?? '') ?: []);
        if ($names !== [] && ! Nameservers::areValid($names)) {
            throw ValidationException::withMessages(['nameservers' => __('Enter 2 to 6 different nameservers, like ns1.example.com, one on each line.')]);
        }
        Setting::write(['nameservers' => implode("\n", $names)]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Nameservers saved.')]);

        return to_route('admin.domain-settings.edit');
    }

    public function registrar(Request $request, string $registrar): RedirectResponse
    {
        $method = $this->registrars->all()[$registrar] ?? abort(404);
        $setting = $this->registrars->setting($registrar);
        $isEnabled = $request->boolean('is_enabled');

        $rules = [];
        foreach ($method->fields() as $field) {
            $isKept = $field['type'] === 'secret' && $setting->value($field['name']) !== '';
            $rules['config.'.$field['name']] = [Rule::requiredIf($isEnabled && ! $isKept), 'nullable', 'string', 'max:2000'];
        }
        $data = $request->validate($rules, attributes: array_column(
            array_map(fn (array $field) => ['config.'.$field['name'], $field['label']], $method->fields()), 1, 0,
        ));

        $config = [];
        foreach ($method->fields() as $field) {
            $value = $data['config'][$field['name']] ?? null;
            // An empty secret keeps the old one: the browser never had it.
            $config[$field['name']] = $field['type'] === 'secret' && blank($value) ? $setting->value($field['name']) : $value;
        }

        $setting->fill([
            'is_enabled' => $isEnabled,
            'is_sandbox' => $method instanceof AutomaticRegistrar && $request->boolean('is_sandbox'),
            'config' => $config,
        ])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name saved.', ['name' => $method->name()])]);

        return to_route('admin.domain-settings.edit');
    }

    public function test(string $registrar): RedirectResponse
    {
        $method = $this->registrars->automatic($registrar) ?? abort(404);
        $setting = $this->registrars->setting($registrar);
        foreach ($method->fields() as $field) {
            if ($setting->value($field['name']) === '') {
                throw ValidationException::withMessages(['test' => __('Fill in and save the account details first.')]);
            }
        }

        try {
            $method->test();
        } catch (RegistrarException $e) {
            throw ValidationException::withMessages(['test' => $e->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('The connection to :name works.', ['name' => $method->name()])]);

        return to_route('admin.domain-settings.edit');
    }
}
