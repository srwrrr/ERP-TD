<?php

namespace App\Http\Middleware;

use App\Support\ModuleRegistry;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role?->name,
                    'has_full_access' => $user->has_full_access,
                    // Used only to show/hide menu items. The backend enforces every permission itself.
                    'permissions' => $user->permissionSlugs(),
                    'branches' => $user->branches()->get(['branches.id', 'branches.name', 'branches.code']),
                ] : null,
            ],
            'modules' => $user ? $this->sidebar($user) : [],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }

    /** Modules and screens the user can at least view. */
    private function sidebar($user): array
    {
        $out = [];
        foreach (ModuleRegistry::all() as $m) {
            $screens = [];
            foreach ($m['screens'] as $s) {
                if ($user->hasPermission(ModuleRegistry::slug($m['slug'], $s['slug'], 'view'))) {
                    $screens[] = ['name' => $s['name'], 'url' => "/modules/{$m['slug']}/{$s['slug']}"];
                }
            }
            if ($screens) {
                $out[] = ['name' => $m['name'], 'slug' => $m['slug'], 'icon' => $m['icon'], 'screens' => $screens];
            }
        }

        return $out;
    }
}
