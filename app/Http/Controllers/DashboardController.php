<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Chat;
use App\Models\FinancialExpense;
use App\Models\HrisAttendance;
use App\Models\Message;
use App\Models\StockItem;
use App\Models\SystemActivity;
use App\Services\StudioHelper;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function stats()
    {
        $actor = auth()->user();
        if (!$actor) {
            return response()->json(['error' => 'Not found'], 404);
        }
        $user = $actor->getEffectiveOwner();
        $role = $actor->getNormalizedRole();

        $today = Carbon::today('Asia/Jakarta');

        $totalConversations = 0;
        $activeHotLeads = 0;
        $totalChatsAll = 0;
        $aiResolvedChats = 0;
        $resolutionRate = 0;
        $pendingTakeovers = 0;
        $messagesSentToday = 0;

        // Owner, Finance & Admin CS see chat / lead KPIs
        if ($role === 'owner' || $role === 'admin_cs' || $role === 'finance') {
            $totalConversations = Chat::where('user_id', $user->id)
                ->whereHas('messages')
                ->whereDate('updated_at', $today)
                ->count();

            $activeHotLeads = Chat::where('user_id', $user->id)
                ->where('lead_score', 'Hot')
                ->count();

            // BUG-12: Only count conversations that have at least 1 incoming client message;
            // AI-resolved requires at least 1 AI reply and no human takeover.
            $totalChatsAll = Chat::where('user_id', $user->id)
                ->whereHas('messages', fn ($q) => $q->where('sender', 'client'))
                ->count();

            $aiResolvedChats = Chat::where('user_id', $user->id)
                ->whereHas('messages', fn ($q) => $q->where('sender', 'client'))
                ->whereHas('messages', fn ($q) => $q->where('sender', 'ai'))
                ->where('is_human_takeover', false)
                ->count();

            $resolutionRate = $totalChatsAll > 0 ? (int) round(($aiResolvedChats / $totalChatsAll) * 100) : 0;

            $pendingTakeovers = Chat::where('user_id', $user->id)
                ->whereHas('messages', fn ($q) => $q->where('sender', 'client'))
                ->where('is_human_takeover', true)
                ->count();

            $messagesSentToday = Message::whereHas('chat', fn ($q) => $q->where('user_id', $user->id))
                ->where('sender', 'ai')
                ->whereDate('created_at', $today)
                ->count();
        }

        // Production summary for Divisi Produksi, Owner & Finance
        $productionSummary = null;
        if ($role === 'owner' || $role === 'production' || $role === 'finance') {
            $inProduction = Booking::where('user_id', $user->id)
                ->whereRaw("LOWER(COALESCE(production_status, '')) NOT IN ('delivery', 'selesai', 'selesai & terkirim', 'delivered', 'completed', 'done')")
                ->where(function ($q) use ($today) {
                    $q->whereDate('event_date', '<', $today)
                      ->orWhereRaw("LOWER(COALESCE(production_status, 'pre-event')) NOT IN ('', 'pre-event', 'pre event')");
                })
                ->count();
            $lowStockCount = StockItem::where('user_id', $user->id)
                ->whereColumn('stock_system', '<=', 'min_stock')
                ->count();
            $productionSummary = [
                'in_production' => $inProduction,
                'low_stock_items' => $lowStockCount,
            ];
        }

        // Finance summary for Finance & Owner
        $financeSummary = null;
        if ($role === 'owner' || $role === 'finance') {
            $bookingsAll = Booking::where('user_id', $user->id)->get();
            $cashIn = (float) $bookingsAll->sum('paid_amount');
            $receivables = (float) $bookingsAll->sum(fn ($b) => max(0, (float) $b->package_price - (float) $b->paid_amount));
            $expensesTotal = (float) FinancialExpense::where('user_id', $user->id)->sum('amount');
            $financeSummary = [
                'cash_in' => $cashIn,
                'receivables' => $receivables,
                'expenses' => $expensesTotal,
                'net_cash' => $cashIn - $expensesTotal,
            ];
        }

        $actQuery = SystemActivity::where('user_id', $user->id)->orderBy('created_at', 'desc')->orderBy('id', 'desc');
        if ($role === 'admin_cs') {
            $actQuery->where(function ($q) use ($actor) {
                $q->where('actor', $actor->name)
                  ->orWhereIn('type', [
                      'chat_in', 'chat_out', 'follow_up', 'Takeover', 'Handler',
                      'booking_created', 'booking_updated', 'production_updated',
                      'quotation_created', 'quotation_updated', 'quotation_approved', 'quotation_converted',
                      'lead_created', 'lead_updated',
                  ]);
            });
        } elseif ($role === 'production') {
            $actQuery->where(function ($q) use ($actor) {
                $q->where('actor', $actor->name)
                  ->orWhereIn('type', [
                      'production_updated',
                      'stock_item_saved',
                      'stock_opname', 'stock_opname_submitted', 'stock_opname_approved', 'stock_opname_rejected',
                      'stock_purchase', 'stock_purchase_submitted', 'stock_purchase_approved', 'stock_purchase_rejected',
                  ]);
            });
        }

        $activities = $actQuery->take(10)->get();
        \App\Services\StudioHelper::enrichDeletedSubjects($user->id, $activities);
        $ownerName = $user->name ?: 'Owner';

        $activities = $activities->map(function ($act) use ($ownerName) {
            $desc = $act->desc ?: ($act->description ?? '');
            $title = $act->title ?: ucwords(str_replace('_', ' ', $act->type ?: 'Aktivitas Sistem'));
            $actorName = $act->actor ?: (($act->type === 'chat_in' || str_contains((string) $act->type, 'follow_up')) ? 'Sistem' : $ownerName);
            $icon = $act->icon ?: 'fa-solid fa-bell';
            $color = $act->color ?: 'purple';

            if ($color === 'purple') $colorCode = 'var(--primary)';
            elseif ($color === 'green') $colorCode = '#50cd89';
            elseif ($color === 'orange') $colorCode = '#ffc700';
            elseif ($color === 'blue') $colorCode = '#009EF7';
            elseif ($color === 'red') $colorCode = '#f1416c';
            else $colorCode = '#a1a5b7';

            return [
                'type' => $act->type,
                'actor' => $actorName,
                'actor_role' => $act->actor_role ?: null,
                'title' => $title,
                'desc' => $desc ?: $title,
                'icon' => $icon,
                'color' => $colorCode,
                'subject_type' => $act->subject_type,
                'subject_id' => $act->subject_id,
                'is_deleted_subject' => (bool) ($act->is_deleted_subject ?? false),
                'time' => $act->created_at ? $act->created_at->locale('id')->diffForHumans() : '',
                'timestamp' => $act->created_at ? $act->created_at->timestamp : 0,
            ];
        });

        return response()->json([
            'role' => $role,
            'total_conversations' => $totalConversations,
            'active_hot_leads' => $activeHotLeads,
            'resolution_rate' => $resolutionRate,
            'total_chats_all' => $totalChatsAll,
            'ai_resolved_chats' => $aiResolvedChats,
            'pending_takeovers' => $pendingTakeovers,
            'messages_sent_today' => $messagesSentToday,
            'production_summary' => $productionSummary,
            'finance_summary' => $financeSummary,
            'feed' => $activities->values(),
        ]);
    }
}
