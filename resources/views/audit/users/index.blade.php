@extends('layouts.app')

@section('title', 'User Management')

@section('content')
    <div class="space-y-6" x-data="{ search: '', roleFilter: 'all', showCreateModal: false }">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                User Management
            </h1>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Administers platform accounts and role-based access permissions across Admin, Auditor, and Viewer levels to enforce least-privilege audit governance.</p>
            </div>

            <button type="button"
                    @click="showCreateModal = true"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer self-start sm:self-auto">
                <span>+ Add User</span>
            </button>
        </div>

        {{-- Role Summary Cards --}}
        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
            @foreach ($roles as $role)
                @php
                    $count = $users->where('role', $role)->count();
                @endphp
                <div class="rounded-2xl p-5 shadow-sm border {{ $role->value === 'admin' ? 'bg-[#2B1919] text-white border-[#492322]' : 'bg-white text-slate-900 border-slate-100' }}">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider {{ $role->value === 'admin' ? 'text-[#F4DFD9]' : 'text-slate-500' }}">
                            {{ $role->label() }}
                        </span>
                        <span class="text-2xl font-bold mp-tabular {{ $role->value === 'admin' ? 'text-white' : 'text-[#221D1B]' }}">
                            {{ $count }}
                        </span>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Users Directory Card --}}
        <div class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="relative w-full sm:max-w-xs">
                    <input type="text"
                           x-model="search"
                           placeholder="Search name, email, or department..."
                           class="w-full rounded-xl border border-slate-200 bg-slate-50 focus:bg-white pl-3.5 pr-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#B92622] focus:ring-2 focus:ring-[#B92622]/15 focus:outline-none">
                </div>

                <div class="flex items-center gap-1.5 bg-slate-100 p-1 rounded-xl self-start sm:self-auto">
                    @foreach (['all' => 'All', 'admin' => 'Admin', 'auditor' => 'Auditor', 'viewer' => 'Viewer'] as $key => $label)
                        <button type="button"
                                @click="roleFilter = '{{ $key }}'"
                                :class="roleFilter === '{{ $key }}' ? 'bg-white text-[#221D1B] shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                                class="px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer">
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-3.5">User</th>
                            <th class="px-6 py-3.5">Department</th>
                            <th class="px-6 py-3.5">Auth Method</th>
                            <th class="px-6 py-3.5">Last Login</th>
                            <th class="px-6 py-3.5">Role &amp; Status Policy</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @foreach ($users as $managedUser)
                            @php
                                $searchIndex = strtolower($managedUser->name.' '.$managedUser->email.' '.($managedUser->department ?? ''));
                                $isCurrentUser = auth()->user()->is($managedUser);
                            @endphp
                            <tr x-show="(roleFilter === 'all' || roleFilter === '{{ $managedUser->role->value }}') && ('{{ addslashes($searchIndex) }}'.includes(search.toLowerCase()))"
                                class="hover:bg-slate-50/70 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-full bg-[#2B1919] text-white text-xs font-bold flex items-center justify-center shrink-0">
                                            {{ $managedUser->initials() }}
                                        </div>
                                        <div>
                                            <div class="font-semibold text-slate-900 flex items-center gap-2">
                                                <span>{{ $managedUser->name }}</span>
                                                @if ($isCurrentUser)
                                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-[#FFF2F1] text-[#B92622]">You</span>
                                                @endif
                                            </div>
                                            <div class="text-xs text-slate-500">
                                                {{ $auditContext['piiMasked'] && ! $isCurrentUser ? preg_replace('/(^.).+(@.+)/', '$1***$2', $managedUser->email) : $managedUser->email }}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-slate-600 text-xs font-medium">
                                    {{ $managedUser->department ?? 'Internal Audit' }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    @if ($managedUser->google_id)
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            Google SSO
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-medium bg-slate-100 text-slate-700 border border-slate-200">
                                            Directory Password
                                        </span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-xs text-slate-500 mp-tabular">
                                    {{ $managedUser->last_login_at ? $managedUser->last_login_at->diffForHumans() : 'Never' }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <form method="POST" action="{{ route('audit.users.update', $managedUser) }}" class="flex items-center gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="department" value="{{ $managedUser->department }}">

                                        <select name="role"
                                                {{ $isCurrentUser ? 'disabled' : '' }}
                                                class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-800 focus:border-[#B92622] focus:outline-none disabled:bg-slate-100 disabled:text-slate-500">
                                            @foreach ($roles as $roleOption)
                                                <option value="{{ $roleOption->value }}" @selected($managedUser->role === $roleOption)>
                                                    {{ $roleOption->label() }}
                                                </option>
                                            @endforeach
                                        </select>

                                        <select name="is_active"
                                                {{ $isCurrentUser ? 'disabled' : '' }}
                                                class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-800 focus:border-[#B92622] focus:outline-none disabled:bg-slate-100 disabled:text-slate-500">
                                            <option value="1" @selected($managedUser->is_active)>Active</option>
                                            <option value="0" @selected(! $managedUser->is_active)>Suspended</option>
                                        </select>

                                        @unless ($isCurrentUser)
                                            <button type="submit"
                                                    class="px-3 py-1.5 rounded-lg bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold transition-colors cursor-pointer">
                                                Save
                                            </button>
                                        @endunless
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Provision User Modal --}}
        <div x-show="showCreateModal"
             x-cloak
             class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#221D1B]/45 backdrop-blur-[1px]">
            <div @click.outside="showCreateModal = false"
                 class="w-full max-w-md rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden">
                <div class="bg-[#221D1B] text-white px-6 py-4 flex items-center justify-between">
                    <h2 class="text-base font-bold">Provision Audit User</h2>
                    <button type="button" @click="showCreateModal = false" class="text-slate-300 hover:text-white cursor-pointer">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form method="POST" action="{{ route('audit.users.store') }}" class="p-6 space-y-4">
                    @csrf
                    <div>
                        <label for="new_name" class="block text-xs font-semibold text-slate-700 mb-1">Full Name</label>
                        <input id="new_name" name="name" type="text" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm focus:border-[#B92622] focus:outline-none">
                    </div>
                    <div>
                        <label for="new_email" class="block text-xs font-semibold text-slate-700 mb-1">Work Email</label>
                        <input id="new_email" name="email" type="email" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm focus:border-[#B92622] focus:outline-none">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="new_role" class="block text-xs font-semibold text-slate-700 mb-1">RBAC Role</label>
                            <select id="new_role" name="role" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm focus:border-[#B92622] focus:outline-none">
                                @foreach ($roles as $roleOption)
                                    <option value="{{ $roleOption->value }}">{{ $roleOption->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="new_department" class="block text-xs font-semibold text-slate-700 mb-1">Department</label>
                            <input id="new_department" name="department" type="text" placeholder="Internal Audit" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm focus:border-[#B92622] focus:outline-none">
                        </div>
                    </div>
                    <div>
                        <label for="new_password" class="block text-xs font-semibold text-slate-700 mb-1">Temporary Password</label>
                        <input id="new_password" name="password" type="password" required minlength="8" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm focus:border-[#B92622] focus:outline-none">
                    </div>
                    <div class="pt-2 flex items-center justify-end gap-2">
                        <button type="button" @click="showCreateModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold cursor-pointer">
                            Create User
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
