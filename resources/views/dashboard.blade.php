<x-layouts.app :title="__('Dashboard')">
    <div class="mx-auto w-full max-w-7xl space-y-8">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-medium text-indigo-600">{{ __('Panel administrativo') }}</p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">
                    {{ __('Hola, :name', ['name' => $user->name]) }}
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ __('Este es el resumen general de :app.', ['app' => config('app.name', 'Laravel')]) }}
                </p>
            </div>
            <p class="text-sm text-slate-500">
                {{ __('Última actualización: :date', ['date' => now()->format('d/m/Y H:i')]) }}
            </p>
        </div>

        {{-- Stats --}}
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-slate-500">{{ __('Usuarios registrados') }}</p>
                    <span class="flex size-9 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                            <circle cx="9" cy="7" r="4" />
                            <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                            <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                        </svg>
                    </span>
                </div>
                <p class="mt-4 text-3xl font-semibold tracking-tight text-slate-900">{{ number_format($usersCount) }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ __('Total de cuentas con acceso al sistema.') }}</p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-slate-500">{{ __('Cuentas verificadas') }}</p>
                    <span class="flex size-9 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m9 12 2 2 4-4" />
                            <path d="M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                        </svg>
                    </span>
                </div>
                <p class="mt-4 text-3xl font-semibold tracking-tight text-slate-900">{{ number_format($verifiedUsersCount) }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ __('Usuarios con correo confirmado.') }}</p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-slate-500">{{ __('Tu sesión') }}</p>
                    <span class="flex size-9 items-center justify-center rounded-lg bg-sky-50 text-sky-600">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="11" width="18" height="10" rx="2" />
                            <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                        </svg>
                    </span>
                </div>
                <p class="mt-4 text-sm font-semibold text-slate-900">{{ $user->email }}</p>
                <p class="mt-1 text-xs text-slate-500">
                    {{ __('Ingresaste el :date', ['date' => $user->last_login_at?->format('d/m/Y H:i') ?? __('primer ingreso')]) }}
                </p>
            </div>
        </div>

        {{-- Recent users --}}
        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Usuarios recientes') }}</h2>
                    <p class="mt-0.5 text-xs text-slate-500">{{ __('Las últimas 5 cuentas creadas en el sistema.') }}</p>
                </div>
            </div>

            @if ($recentUsers->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-slate-500">
                    {{ __('Aún no hay usuarios registrados.') }}
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th scope="col" class="px-5 py-3">{{ __('Nombre') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('Correo') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('Estado') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('Registro') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($recentUsers as $recentUser)
                                <tr class="hover:bg-slate-50/70">
                                    <td class="whitespace-nowrap px-5 py-3.5 font-medium text-slate-900">
                                        {{ $recentUser->name }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-slate-600">
                                        {{ $recentUser->email }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3.5">
                                        @if ($recentUser->email_verified_at)
                                            <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">
                                                {{ __('Verificado') }}
                                            </span>
                                        @else
                                            <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-700">
                                                {{ __('Pendiente') }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-slate-500">
                                        {{ $recentUser->created_at?->format('d/m/Y H:i') }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-layouts.app>
