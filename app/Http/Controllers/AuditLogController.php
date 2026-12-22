<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $query = AuditLog::query();

        // Default filter tanggal: periode bulan ini. Bila user sudah mengirim
        // parameter tanggal (termasuk dikosongkan), hormati pilihan user.
        if (! $request->has('date_from') && ! $request->has('date_to')) {
            $request->merge([
                'date_from' => now()->startOfMonth()->toDateString(),
                'date_to' => now()->endOfMonth()->toDateString(),
            ]);
        }

        if ($request->filled('q')) {
            $q = trim((string) $request->q);
            $like = '%'.strtolower($q).'%';

            $query->where(function ($sub) use ($like) {
                $sub->whereRaw('LOWER(description) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(actor_label) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(subject_id) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(event) LIKE ?', [$like]);
            });
        }

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        if ($request->filled('event')) {
            if (str_ends_with((string) $request->event, '*')) {
                $query->where('event', 'like', substr((string) $request->event, 0, -1).'%');
            } else {
                $query->where('event', $request->event);
            }
        }

        if ($request->filled('source')) {
            $query->where('source', $request->source);
        }

        if ($request->filled('actor_type')) {
            $query->where('actor_type', $request->actor_type);
        }

        if ($request->filled('actor')) {
            $query->where(function ($sub) use ($request) {
                $sub->where('actor_id', (string) $request->actor)
                    ->orWhere('actor_label', 'like', '%'.$request->actor.'%');
            });
        }

        if ($request->filled('subject')) {
            $subject = (string) $request->subject;

            if (str_contains($subject, ':')) {
                [$type, $id] = explode(':', $subject, 2);
                $query->where('subject_type', $type)->where('subject_id', $id);
            } else {
                $query->where(function ($sub) use ($subject) {
                    $sub->where('subject_type', $subject)
                        ->orWhere('subject_id', $subject);
                });
            }
        }

        if ($request->filled('subject_type')) {
            $query->where('subject_type', $request->subject_type);
        }

        if ($request->filled('subject_id')) {
            $query->where('subject_id', (string) $request->subject_id);
        }

        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->date_from.' 00:00:00');
        }

        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->date_to.' 23:59:59');
        }

        $logs = $query->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $categories = AuditLog::query()->distinct()->orderBy('category')->pluck('category');
        $events = AuditLog::query()->distinct()->orderBy('event')->pluck('event');
        $sources = AuditLog::query()->distinct()->orderBy('source')->pluck('source');

        return view('audit-logs.index', compact('logs', 'categories', 'events', 'sources'));
    }

    public function show(AuditLog $auditLog)
    {
        $subjectUser = null;

        if ($auditLog->subject_type === 'user' && $auditLog->subject_id) {
            $subjectUser = User::withTrashed()->with(['role', 'organizationUnit'])->find($auditLog->subject_id);
        }

        $subjectLabel = $auditLog->subject_type
            ? class_basename((string) $auditLog->subject_type).' #'.$auditLog->subject_id
            : null;

        return view('audit-logs.show', compact('auditLog', 'subjectUser', 'subjectLabel'));
    }
}
