<?php

namespace App\Http\Controllers;

use App\Models\SystemActivity;
use App\Services\StudioHelper;
use Illuminate\Http\Request;

class SystemActivityController extends Controller
{
    protected function getUser()
    {
        $user = auth()->user();
        return $user ? $user->getEffectiveOwner() : null;
    }

    public function getActivities()
    {
        $actorUser = auth()->user();
        $user = $this->getUser();
        if (!$user || !$actorUser) {
            return response()->json([]);
        }

        $role = $actorUser->getNormalizedRole();

        $query = SystemActivity::where('user_id', $user->id)
            ->orderBy('created_at', 'desc');

        // SEC-09 RBAC Activity scoping
        if ($role === 'admin_cs') {
            $query->where(function ($q) use ($actorUser) {
                $q->where('actor', $actorUser->name)
                  ->orWhereIn('type', [
                      'chat_in', 'chat_out', 'follow_up', 'Takeover', 'Handler',
                      'booking_created', 'booking_updated', 'production_updated',
                      'quotation_created', 'quotation_updated', 'quotation_approved', 'quotation_converted',
                      'lead_created', 'lead_updated',
                      'package_created', 'package_updated', 'package_deleted',
                  ]);
            });
        } elseif ($role === 'production') {
            $query->where(function ($q) use ($actorUser) {
                $q->where('actor', $actorUser->name)
                  ->orWhereIn('type', [
                      'production_updated',
                      'stock_item_saved',
                      'stock_opname', 'stock_opname_submitted', 'stock_opname_approved', 'stock_opname_rejected',
                      'stock_purchase', 'stock_purchase_submitted', 'stock_purchase_approved', 'stock_purchase_rejected',
                  ]);
            });
        }

        $activities = $query->take(100)->get();
        StudioHelper::enrichDeletedSubjects($user->id, $activities);
        $ownerName = $user->name ?: 'Owner';

        $activities->transform(function ($item) use ($ownerName) {
            $desc = $item->desc ?: ($item->description ?? '');
            $title = $item->title;
            $actor = $item->actor;
            $icon = $item->icon;
            $color = $item->color;

            if (empty($actor)) {
                $actor = ($item->type === 'chat_in' || str_contains((string) $item->type, 'follow_up')) ? 'Sistem' : $ownerName;
            }

            if (empty($title)) {
                $title = match ($item->type) {
                    'team_invited' => 'Undang Anggota Tim',
                    'team_activated' => 'Anggota Tim Bergabung',
                    'team_reset_password' => 'Reset Password Anggota',
                    'chat_in' => 'Chat Masuk',
                    'Balasan Admin', 'chat_out' => 'Balasan Admin',
                    'Balasan AI' => 'Balasan AI',
                    'invoice_created' => 'Invoice Baru Dibuat',
                    'quotation_created' => 'Quotation Baru Dibuat',
                    'package_created' => 'Paket Baru',
                    'package_updated' => 'Paket Diperbarui',
                    'package_deleted' => 'Paket Dihapus',
                    'follow_up' => 'Follow-Up Otomatis',
                    'Lead' => 'Aktivitas Lead',
                    default => ucwords(str_replace('_', ' ', $item->type ?: 'Aktivitas Sistem')),
                };
            }

            $item->title = $title;
            $item->desc = $desc ?: $title;
            $item->actor = $actor;
            $item->actor_role = $item->actor_role ?: null;
            $item->icon = $icon ?: 'fa-bolt';
            $item->color = $color ?: 'purple';
            $item->is_deleted_subject = (bool) ($item->is_deleted_subject ?? false);

            return $item;
        });

        return response()->json($activities);
    }

    public function addActivity(Request $request)
    {
        $user = $this->getUser();
        $currentUser = auth()->user();
        if (!$user || !$currentUser) {
            return response()->json(['success' => false], 401);
        }

        $actor = $request->input('actor') === 'Sistem' ? 'Sistem' : ($currentUser->name ?: 'Owner');

        StudioHelper::logActivity(
            $user->id,
            strip_tags((string) $request->input('type', 'general')),
            strip_tags((string) $request->input('title', 'Aktivitas')),
            strip_tags((string) $request->input('desc', '')),
            strip_tags((string) $request->input('icon', 'fa-solid fa-bell')),
            strip_tags((string) $request->input('color', 'purple')),
            $request->input('subject_type'),
            $request->input('subject_id'),
            $actor
        );

        return response()->json(['success' => true]);
    }
}
