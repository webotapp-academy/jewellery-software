{{--
    Status pill with one colour per meaning, so a cancelled invoice never shows green.
    Statuses that mean different things per module (received, sold) stay neutral.
    <x-status-badge :status="$invoice->status" />
--}}
@props(['status'])
@php
    $tones = [
        'emerald' => ['available', 'paid', 'completed', 'delivered', 'approved', 'verified', 'active', 'present', 'success', 'sent', 'in_stock', 'matured', 'ready'],
        'amber' => ['pending', 'pending_approval', 'partial', 'in_progress', 'in_production', 'metal_issued', 'ordered', 'dispatched', 'reserved', 'draft', 'estimate', 'half_day', 'credit', 'stone_setting', 'polishing', 'finishing', 'qc'],
        'rose' => ['cancelled', 'rejected', 'failed', 'lost', 'damaged', 'absent', 'unpaid', 'blocked_inactive', 'returned'],
    ];
    $classes = [
        'emerald' => 'bg-emerald-100 text-emerald-800',
        'amber' => 'bg-amber-100 text-amber-800',
        'rose' => 'bg-rose-100 text-rose-800',
        'slate' => 'bg-slate-100 text-slate-700',
    ];
    $key = strtolower((string) $status);
    $tone = collect($tones)->search(fn ($statuses) => in_array($key, $statuses, true)) ?: 'slate';
@endphp
<span {{ $attributes->class(['inline-block px-2 py-0.5 text-xs font-medium rounded-full whitespace-nowrap', $classes[$tone]]) }}>{{ ucfirst(str_replace('_', ' ', $key)) }}</span>
