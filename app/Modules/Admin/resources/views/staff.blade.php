@extends('core::layouts.app')

@section('header', 'Staff, Attendance, Shifts & Salary Management')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="space-y-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-sm font-semibold text-slate-800 mb-3">Register Staff / Employee</h2>
            <form action="{{ route('admin.staff.store') }}" method="POST" class="space-y-2.5 text-xs">
                @csrf
                <x-input id="staff-name" label="Full name" type="text" name="name" required class="border border-slate-300 rounded-lg px-3 py-2" />
                <div class="grid grid-cols-2 gap-2">
                    <x-input id="staff-email" label="Email" type="email" name="email" required class="border border-slate-300 rounded-lg px-2.5 py-2" />
                    <x-input id="staff-password" label="Password" type="password" name="password" required minlength="6" hint="At least 6 characters" autocomplete="new-password" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <x-select id="staff-branch" label="Branch" name="branch_id" class="border border-slate-300 rounded-lg px-2 py-2">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</x-select>
                    <x-select id="staff-role" label="Role" name="role" class="border border-slate-300 rounded-lg px-2 py-2">
                        <option value="salesperson">Salesperson</option>
                        <option value="cashier">Cashier</option>
                        <option value="manager">Manager</option>
                        <option value="artisan">Artisan (Karigar)</option>
                        <option value="accountant">Accountant</option>
                    </x-select>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <x-input id="staff-salary" label="Salary ₹" type="number" min="0" inputmode="decimal" name="salary" class="border border-slate-300 rounded-lg px-2 py-2" />
                    <x-input id="staff-commission" label="Commission %" type="number" min="0" step="0.1" inputmode="decimal" name="commission_rate" class="border border-slate-300 rounded-lg px-2 py-2" />
                    <x-input id="staff-target" label="Monthly target ₹" type="number" min="0" inputmode="decimal" name="monthly_target" class="border border-slate-300 rounded-lg px-2 py-2" />
                </div>
                <button type="submit" class="btn w-full bg-amber-600 hover:bg-amber-700 text-white font-semibold py-2 rounded-lg">Add Staff</button>
            </form>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-sm font-semibold text-slate-800 mb-3">Mark Today's Attendance</h2>
            <form action="{{ route('admin.attendance') }}" method="POST" class="space-y-2.5 text-xs">
                @csrf
                <x-select id="attendance-user" label="Employee" name="user_id" class="border border-slate-300 rounded-lg px-3 py-2">@foreach($users->where('is_active', true) as $u)<option value="{{ $u->id }}">{{ $u->name }} ({{ $u->role }})</option>@endforeach</x-select>
                <div class="grid grid-cols-2 gap-2">
                    <x-select id="attendance-shift" label="Shift" name="shift" class="border border-slate-300 rounded-lg px-2 py-2"><option value="general">General Shift</option><option value="morning">Morning</option><option value="evening">Evening</option></x-select>
                    <x-select id="attendance-status" label="Status" name="status" class="border border-slate-300 rounded-lg px-2 py-2"><option value="present">Present</option><option value="half_day">Half Day</option><option value="absent">Absent</option></x-select>
                </div>
                <button type="submit" class="btn w-full bg-slate-900 hover:bg-slate-700 text-white font-semibold py-2 rounded-lg">Mark Attendance</button>
            </form>
        </div>
    </div>

    <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-5">
        <h2 class="text-base font-semibold text-slate-800 mb-3">Staff Directory & Targets</h2>
        <div class="table-scroll">
            <table class="w-full text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr><th class="px-3 py-2 text-left">Emp Code / Name</th><th class="px-3 py-2 text-left">Role & Branch</th><th class="px-3 py-2 text-right">Salary</th><th class="px-3 py-2 text-right">Comm %</th><th class="px-3 py-2 text-right">Target</th><th class="px-3 py-2 text-right">Action</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($users as $u)
                        <tr>
                            <td class="px-3 py-2"><div class="font-semibold">{{ $u->name }}</div><div class="text-slate-400">{{ $u->employee_code }} · {{ $u->email }}</div></td>
                            <td class="px-3 py-2 capitalize">{{ $u->role }} · {{ $u->branch->code ?? 'HQ' }}@unless($u->is_active) <x-status-badge status="inactive" />@endunless</td>
                            <td class="px-3 py-2 text-right">@inr($u->salary, 0)</td>
                            <td class="px-3 py-2 text-right">{{ $u->commission_rate }}%</td>
                            <td class="px-3 py-2 text-right font-semibold">@inr($u->monthly_target, 0)</td>
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                @if(auth()->id() === $u->id)
                                    <span class="text-slate-400">Current</span>
                                @else
                                    @can('manage', 'staff')
                                    <form action="{{ route('admin.staff.active', $u) }}" method="POST" class="inline" @if($u->is_active) data-confirm="Deactivate {{ $u->name }}? They will be signed out and can't sign in until reactivated." @endif>
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="active" value="{{ $u->is_active ? 0 : 1 }}">
                                        <button type="submit" class="text-slate-600 hover:underline">{{ $u->is_active ? 'Deactivate' : 'Reactivate' }}</button>
                                    </form>
                                    <span class="text-slate-300" aria-hidden="true">·</span>
                                    <form action="{{ route('admin.staff.destroy', $u) }}" method="POST" class="inline" data-confirm="Delete employee {{ $u->name }}?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-rose-600 hover:underline">Delete</button>
                                    </form>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-6 text-center text-sm text-slate-500">No staff yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <h3 class="text-sm font-semibold text-slate-800 mt-6 mb-2">Today's Attendance</h3>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-xs">
            @forelse($attendances as $att)
                <div class="border rounded-lg p-2 flex justify-between">
                    <span>{{ $att->user->name ?? '' }}</span>
                    <x-status-badge :status="$att->status" />
                </div>
            @empty
                <div class="text-slate-400 col-span-3">No attendance marked today yet.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection

