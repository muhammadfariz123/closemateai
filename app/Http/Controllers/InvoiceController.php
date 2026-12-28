<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Invoice;
use App\Models\InvoicePackage;
use App\Models\Payment;
use App\Models\StudioPackage;
use App\Services\StudioHelper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class InvoiceController extends Controller
{
    protected function getUser()
    {
        $user = auth()->user();
        return $user ? $user->getEffectiveOwner() : null;
    }

    protected function ensureSchemaReady()
    {
        static $ready = false;
        if ($ready) {
            return;
        }
        $ready = true;
    }

    protected function generateInvoiceNumberLocked(int $ownerId, ?string $invoiceDate = null, ?string $format = null): string
    {
        return DB::transaction(function () use ($ownerId, $invoiceDate, $format) {
            try {
                $dt = $invoiceDate ? Carbon::parse($invoiceDate, 'Asia/Jakarta') : Carbon::now('Asia/Jakarta');
            } catch (\Throwable $e) {
                $dt = Carbon::now('Asia/Jakarta');
            }
            $yyyy = $dt->format('Y');
            $yy = $dt->format('y');
            $mm = $dt->format('m');
            $dd = $dt->format('d');

            $fmt = trim((string) ($format ?: 'INV-{YYYY}{MM}-{SEQ3}'));
            if (!preg_match('/\{SEQ[0-9]*\}/', $fmt)) {
                $fmt = 'INV-{YYYY}{MM}-{SEQ3}';
            }

            $baseWithTokens = str_replace(
                ['{YYYY}', '{YY}', '{MM}', '{DD}'],
                [$yyyy, $yy, $mm, $dd],
                $fmt
            );

            preg_match('/\{SEQ([0-9]*)\}/', $baseWithTokens, $seqMatch);
            $padWidth = !empty($seqMatch[1]) ? max(1, (int) $seqMatch[1]) : 3;
            $seqPlaceholder = '__SEQ_TOKEN__';
            $template = preg_replace('/\{SEQ[0-9]*\}/', $seqPlaceholder, $baseWithTokens, 1);

            $prefixBeforeSeq = explode($seqPlaceholder, $template)[0];
            $existing = Invoice::where('user_id', $ownerId)
                ->where('invoice_number', 'like', $prefixBeforeSeq . '%')
                ->lockForUpdate()
                ->pluck('invoice_number');

            $regexPattern = '/^' . str_replace($seqPlaceholder, '(\d+)', preg_quote($template, '/')) . '$/';
            $maxSeq = 0;
            foreach ($existing as $num) {
                if (preg_match($regexPattern, (string) $num, $m)) {
                    $maxSeq = max($maxSeq, (int) $m[1]);
                } else {
                    $parts = explode('-', (string) $num);
                    $tail = end($parts);
                    if (is_numeric($tail)) {
                        $maxSeq = max($maxSeq, (int) $tail);
                    }
                }
            }

            $nextSeq = str_pad((string) ($maxSeq + 1), $padWidth, '0', STR_PAD_LEFT);
            return str_replace($seqPlaceholder, $nextSeq, $template);
        });
    }

    protected function hydrateInvoicePaymentState(Invoice $invoice): Invoice
    {
        $userId = $invoice->user_id;
        $paymentsQuery = Payment::where('user_id', $userId);

        if (!empty($invoice->booking_id)) {
            $paymentsQuery->where(function ($q) use ($invoice) {
                $q->where('booking_id', $invoice->booking_id)
                  ->orWhere('invoice_id', $invoice->id);
            });
        } else {
            $paymentsQuery->where('invoice_id', $invoice->id);
        }

        $paymentRows = $paymentsQuery->orderBy('payment_date', 'asc')->orderBy('id', 'asc')->get();

        $grandTotal = (float) ($invoice->grand_total ?? 0);

        if ($paymentRows->isNotEmpty()) {
            $totalPaid = (float) $paymentRows->sum('amount');
            $formattedPayments = $paymentRows->map(function ($p) {
                return [
                    'id' => $p->id,
                    'amount' => (float) $p->amount,
                    'date' => $p->payment_date ? Carbon::parse($p->payment_date)->format('Y-m-d') : now('Asia/Jakarta')->format('Y-m-d'),
                    'method' => $p->method ?: 'Transfer Bank',
                    'note' => $p->note ?: 'Pembayaran',
                    'recorded_by' => $p->recorded_by ?: 'System',
                ];
            })->values()->all();

            $remaining = max(0, $grandTotal - $totalPaid);
            $status = 'Belum Dibayar';
            if ($remaining <= 0 && $grandTotal > 0) {
                $status = 'Lunas';
            } elseif ($totalPaid > 0) {
                $status = 'Terbayar Sebagian';
            }

            $dp1Val = (float) $paymentRows->first()->amount;
            $dp2Val = max(0.0, $totalPaid - $dp1Val);

            $invoice->setAttribute('payments', $formattedPayments);
            $invoice->setAttribute('dp1_amount', $dp1Val);
            $invoice->setAttribute('dp2_amount', $dp2Val);
            $invoice->setAttribute('total_dp', $totalPaid);
            $invoice->setAttribute('remaining_balance', $remaining);
            $invoice->setAttribute('payment_status', $status);
        } elseif (!empty($invoice->booking_id)) {
            $booking = Booking::where('user_id', $userId)->find($invoice->booking_id);
            if ($booking) {
                $paid = (float) ($booking->paid_amount ?? 0);
                $remaining = max(0, $grandTotal - $paid);
                $status = $invoice->payment_status ?: 'Belum Dibayar';
                if ($paid >= $grandTotal && $grandTotal > 0) {
                    $status = 'Lunas';
                } elseif ($paid > 0) {
                    $status = 'Terbayar Sebagian';
                } elseif (empty($booking->paid_amount) || (float) $booking->paid_amount === 0.0) {
                    $status = 'Belum Dibayar';
                }
                $dp1Saved = (float) ($invoice->dp1_amount ?? 0);
                $dp1Calc = $paid > 0 ? ($dp1Saved > 0 && $dp1Saved <= $paid ? $dp1Saved : $paid) : 0.0;
                $dp2Calc = max(0.0, $paid - $dp1Calc);
                $invoice->setAttribute('dp1_amount', $dp1Calc);
                $invoice->setAttribute('dp2_amount', $dp2Calc);
                $invoice->setAttribute('total_dp', $paid);
                $invoice->setAttribute('remaining_balance', $remaining);
                $invoice->setAttribute('payment_status', $status);
            }
        }

        return $invoice;
    }

    public function getInvoices()
    {
        $this->ensureSchemaReady();
        try {
            $user = $this->getUser();
            if (!$user) {
                return response()->json([]);
            }

            $invoices = Invoice::where('user_id', $user->id)
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(fn ($inv) => $this->hydrateInvoicePaymentState($inv));

            return response()->json($invoices);
        } catch (\Throwable $e) {
            Log::error('getInvoices error: ' . $e->getMessage());
            return response()->json([]);
        }
    }

    protected function findUserInvoice(int $userId, $idOrNumber): ?Invoice
    {
        $query = Invoice::where('user_id', $userId);
        if (Str::isUuid((string) $idOrNumber)) {
            return $query->where(fn ($q) => $q->where('id', $idOrNumber)->orWhere('invoice_number', $idOrNumber))->first();
        }
        return $query->where('invoice_number', $idOrNumber)->first();
    }

    public function getInvoice($id)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $invoice = $this->findUserInvoice($user->id, $id);
        if (!$invoice) {
            return response()->json(['error' => 'Not found'], 404);
        }
        $this->authorize('view', $invoice);

        return response()->json($this->hydrateInvoicePaymentState($invoice));
    }

    public function addInvoice(Request $request)
    {
        return $this->saveInvoice($request, null);
    }

    public function updateInvoice(Request $request, $id)
    {
        return $this->saveInvoice($request, $id);
    }

    protected function saveInvoice(Request $request, ?string $routeId = null)
    {
        $this->ensureSchemaReady();
        try {
            $actor = auth()->user();
            $user = $this->getUser();
            if (!$user || !$actor) {
                return response()->json(['success' => false, 'error' => 'Unauthorized'], 401);
            }

            $payloadId = $routeId ?: $request->input('id');
            $existing = null;
            if (!empty($payloadId) && Str::isUuid((string) $payloadId)) {
                $existing = Invoice::where('user_id', $user->id)->where('id', $payloadId)->first();
            }

            // SEC-04: Never allow updating/claiming another tenant's invoice UUID or missing route ID
            if ($routeId !== null && !$existing) {
                return response()->json(['success' => false, 'error' => 'Not found'], 404);
            }
            if (!empty($payloadId) && Str::isUuid((string) $payloadId) && !$existing && Invoice::where('id', $payloadId)->exists()) {
                return response()->json(['success' => false, 'error' => 'Not found'], 404);
            }
            if ($existing) {
                $this->authorize('update', $existing);
            }

            $id = $existing ? $existing->id : ($payloadId && Str::isUuid((string) $payloadId) ? (string) $payloadId : Str::uuid()->toString());

            $pkgPrice = $this->parseNumber($request->input('package_price', 0));
            $pkgQty = max(1, (int) $request->input('package_qty', 1));
            $discount = $this->parseNumber($request->input('discount', 0));

            $extraPackages = $request->input('extra_packages', []);
            if (is_string($extraPackages)) {
                $extraPackages = json_decode($extraPackages, true) ?: [];
            }

            $addons = $request->input('addons', []);
            if (is_string($addons)) {
                $addons = json_decode($addons, true) ?: [];
            }

            $subtotalPackage = $pkgPrice * $pkgQty;
            $totalDiscount = $discount;
            foreach ($extraPackages as $ep) {
                $epQty = max(1, (int) ($ep['qty'] ?? 1));
                $epPrice = $this->parseNumber($ep['price'] ?? 0);
                $epDisc = $this->parseNumber($ep['discount'] ?? 0);
                $subtotalPackage += ($epPrice * $epQty);
                $totalDiscount += $epDisc;
            }

            $totalAddon = 0;
            foreach ($addons as $ad) {
                $adQty = max(1, (int) ($ad['qty'] ?? 1));
                $adPrice = $this->parseNumber($ad['price'] ?? 0);
                $totalAddon += ($adPrice * $adQty);
            }

            $grandTotal = max(0, $subtotalPackage + $totalAddon - $totalDiscount);
            $cleanClientName = strip_tags(trim((string) $request->input('client_name', '')));
            if ($cleanClientName === '' || $grandTotal <= 0) {
                return response()->json([
                    'success' => false,
                    'error' => 'Nama klien dan total tagihan lebih dari Rp 0 wajib diisi sebelum menyimpan invoice.',
                ], 422);
            }
            $bookingId = $request->input('booking_id') ?: ($existing ? $existing->booking_id : null);
            if ($bookingId && !Booking::where('user_id', $user->id)->where('id', $bookingId)->exists()) {
                return response()->json(['success' => false, 'error' => 'Booking tidak ditemukan.'], 404);
            }

            // BUG-01: Never overwrite existing payments / booking paid_amount on invoice save!
            // Read current payments from Payment table if booking or existing invoice already has Payment records.
            $canModifyPayments = $actor->isOwner() || $actor->isFinance();
            $paymentsQuery = Payment::where('user_id', $user->id);
            if ($bookingId) {
                $paymentsQuery->where(function ($q) use ($bookingId, $id) {
                    $q->where('booking_id', $bookingId)->orWhere('invoice_id', $id);
                });
            } else {
                $paymentsQuery->where('invoice_id', $id);
            }
            $existingPayments = $paymentsQuery->orderBy('payment_date', 'asc')->get();

            $dp1 = 0;
            $dp2 = 0;
            $totalDp = 0;
            $paymentsArr = [];

            if ($existingPayments->isNotEmpty()) {
                $totalDp = (float) $existingPayments->sum('amount');
                foreach ($existingPayments as $idx => $p) {
                    if ($idx === 0) $dp1 += (float) $p->amount;
                    else $dp2 += (float) $p->amount;
                    $paymentsArr[] = [
                        'id' => $p->id,
                        'amount' => (float) $p->amount,
                        'date' => $p->payment_date ? Carbon::parse($p->payment_date)->format('Y-m-d') : now('Asia/Jakarta')->format('Y-m-d'),
                        'method' => $p->method ?: 'Transfer Bank',
                        'note' => $p->note ?: 'Pembayaran',
                        'recorded_by' => $p->recorded_by ?: 'System',
                    ];
                }
            } elseif ($bookingId && ($linkedBooking = Booking::where('user_id', $user->id)->find($bookingId)) && (float) ($linkedBooking->paid_amount ?? 0) > 0) {
                // Legacy booking without rows in payments table: NEVER lower recorded paid_amount
                $totalDp = (float) $linkedBooking->paid_amount;
                $dp1 = $totalDp;
                $dp2 = 0.0;
                $paymentsArr[] = [
                    'id' => Str::uuid()->toString(),
                    'amount' => $totalDp,
                    'date' => $linkedBooking->payment_date ? Carbon::parse($linkedBooking->payment_date)->format('Y-m-d') : Carbon::now('Asia/Jakarta')->toDateString(),
                    'method' => 'Transfer Bank',
                    'note' => 'Pembayaran Tercatat dari Booking',
                    'recorded_by' => $actor->name,
                ];
            } elseif ($existing) {
                $paymentsArr = is_array($existing->payments) ? $existing->payments : [];
                $totalDp = (float) ($existing->total_dp ?? 0);
                $dp1 = (float) ($existing->dp1_amount ?? 0);
                $dp2 = (float) ($existing->dp2_amount ?? 0);
            } elseif ($canModifyPayments) {
                $reqPayments = $request->input('payments', []);
                if (is_string($reqPayments)) {
                    $reqPayments = json_decode($reqPayments, true) ?: [];
                }
                if (!empty($reqPayments)) {
                    foreach ($reqPayments as $idx => $rp) {
                        $amt = (float) $this->parseNumber($rp['amount'] ?? 0);
                        if ($amt > 0) {
                            $totalDp += $amt;
                            if ($idx === 0) $dp1 += $amt;
                            else $dp2 += $amt;
                            $paymentsArr[] = $rp;
                        }
                    }
                } else {
                    $dp1 = (float) $this->parseNumber($request->input('dp1_amount', 0));
                    $dp2 = (float) $this->parseNumber($request->input('dp2_amount', 0));
                    $totalDp = (float) $this->parseNumber($request->input('total_dp', $dp1 + $dp2));
                    if ($totalDp > 0) {
                        $paymentsArr[] = [
                            'id' => Str::uuid()->toString(),
                            'amount' => $totalDp,
                            'date' => $this->parseDate($request->input('invoice_date')) ?: Carbon::now('Asia/Jakarta')->toDateString(),
                            'method' => 'Transfer Bank',
                            'note' => $request->input('termin_label', 'Pembayaran Awal / DP'),
                            'recorded_by' => $actor->name,
                        ];
                    }
                }
            }

            $remaining = max(0, $grandTotal - $totalDp);
            $paymentStatus = 'Belum Dibayar';
            if ($remaining <= 0 && $grandTotal > 0) {
                $paymentStatus = 'Lunas';
            } elseif ($totalDp > 0) {
                $paymentStatus = 'Terbayar Sebagian';
            }

            $parsedInvDate = $this->parseDate($request->input('invoice_date')) ?: Carbon::now('Asia/Jakarta')->toDateString();

            // BUG-02 & BUG-10: Update keeps existing invoice_number; new invoice generates locked sequential number from invoice_date
            if ($existing) {
                $invoiceNumber = $existing->invoice_number;
            } else {
                $requestedNum = trim((string) $request->input('invoice_number', ''));
                $collision = $requestedNum !== '' && Invoice::where('user_id', $user->id)->where('invoice_number', $requestedNum)->exists();
                if ($requestedNum === '' || $collision) {
                    $invoiceNumber = $this->generateInvoiceNumberLocked($user->id, $parsedInvDate, $user->invoice_format);
                } else {
                    $invoiceNumber = $requestedNum;
                }
            }

            $termsInput = $request->input('terms_and_conditions');
            if (is_string($termsInput)) {
                $termsInput = json_decode($termsInput, true) ?: [$termsInput];
            }

            $rawClientWa = trim((string) $request->input('client_wa', ''));
            if ($rawClientWa !== '' && $rawClientWa !== '-' && !StudioHelper::isValidPhone($rawClientWa)) {
                return response()->json([
                    'success' => false,
                    'error' => 'Nomor WhatsApp tidak valid. Gunakan format 08... atau +62... (minimal 9 digit).',
                ], 422);
            }

            $data = [
                'id' => $id,
                'user_id' => $user->id,
                'booking_id' => $bookingId,
                'invoice_number' => $invoiceNumber,
                'invoice_date' => $parsedInvDate,
                'vendor_name' => strip_tags((string) ($request->input('vendor_name') ?: ($user->business_name ?: 'PENAPICT'))),
                'vendor_address' => strip_tags((string) ($request->input('vendor_address') ?? ($user->vendor_address ?? ''))),
                'client_name' => strip_tags((string) $request->input('client_name', '')),
                'client_wa' => StudioHelper::normalizePhone($rawClientWa),
                'client_address' => strip_tags((string) $request->input('client_address', '')),
                'event_date' => $this->parseDate($request->input('event_date')),
                'termin_label' => strip_tags((string) $request->input('termin_label', 'Uang Muka / DP 1')),
                'package_name' => strip_tags((string) $request->input('package_name', '')),
                'package_price' => $pkgPrice,
                'package_qty' => $pkgQty,
                'discount' => $discount,
                'extra_packages' => $extraPackages,
                'addons' => $addons,
                'subtotal_package' => $subtotalPackage,
                'total_addon' => $totalAddon,
                'total_discount' => $totalDiscount,
                'grand_total' => $grandTotal,
                'dp1_amount' => $dp1,
                'dp2_amount' => $dp2,
                'total_dp' => $totalDp,
                'remaining_balance' => $remaining,
                'payments' => $paymentsArr,
                'payment_status' => $paymentStatus,
                'due_date' => $this->parseDate($request->input('due_date')),
                'bank_name' => strip_tags((string) $request->input('bank_name', $user->bank_name ?: 'BCA')),
                'bank_account_number' => strip_tags((string) $request->input('bank_account_number', $user->bank_account_number ?: '')),
                'bank_account_name' => strip_tags((string) $request->input('bank_account_name', $user->bank_account_name ?: '')),
                'terms_and_conditions' => $termsInput,
                'theme' => $request->input('theme', 'theme-minimalist'),
                'status' => 'saved',
            ];

            $invoice = Invoice::updateOrCreate(['id' => $id], $data);

            // Only seed initial Payment rows when creating a brand new invoice that has initial payments and no prior Payment rows
            if (!$existing && $canModifyPayments && $existingPayments->isEmpty() && $totalDp > 0) {
                Payment::create([
                    'user_id' => $user->id,
                    'booking_id' => $bookingId,
                    'invoice_id' => $invoice->id,
                    'amount' => $totalDp,
                    'payment_date' => $parsedInvDate,
                    'method' => 'Transfer Bank',
                    'note' => $data['termin_label'] ?: 'Pembayaran Awal',
                    'recorded_by' => $actor->name,
                ]);
                if ($bookingId) {
                    StudioHelper::syncPaymentsForBooking($user->id, (int) $bookingId);
                }
            }

            // Bidirectional identity sync: update client name/WA/address/date on linked Booking, sibling Invoices, and Lead without touching Payment records
            if ($bookingId) {
                StudioHelper::syncClientIdentityFromInvoice($user->id, $invoice);
            }

            StudioHelper::logActivity(
                $user->id,
                $existing ? 'invoice_updated' : 'invoice_created',
                $existing ? 'Invoice Diperbarui' : 'Invoice Baru Dibuat',
                ($existing ? 'Memperbarui' : 'Menyimpan') . " invoice {$invoice->invoice_number} untuk klien " . ($invoice->client_name ?: '-'),
                'fa-solid fa-file-invoice-dollar',
                'blue',
                'Invoice',
                (string) $invoice->id,
                $actor->name
            );

            $count = Invoice::where('user_id', $user->id)->count();
            $invoice = $this->hydrateInvoicePaymentState($invoice);

            return response()->json([
                'success' => true,
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'invoice' => $invoice,
                'saved_count' => $count,
                'next_number' => $this->generateInvoiceNumberLocked($user->id, $parsedInvDate, $user->invoice_format),
            ]);
        } catch (\Throwable $e) {
            Log::error('saveInvoice error: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function markPaid($id)
    {
        $this->ensureSchemaReady();
        try {
            $actor = auth()->user();
            $user = $this->getUser();
            if (!$user || !$actor || $actor->isAdminCs() || $actor->isProduction()) {
                return response()->json(['success' => false, 'error' => 'Hanya Owner atau Finance yang dapat melunasi invoice.'], 403);
            }

            $invoice = $this->findUserInvoice($user->id, $id);
            if (!$invoice) {
                return response()->json(['error' => 'Not found'], 404);
            }
            $this->authorize('update', $invoice);

            DB::transaction(function () use ($user, $actor, $invoice) {
                if ($invoice->booking_id) {
                    $booking = Booking::where('user_id', $user->id)->find($invoice->booking_id);
                    if ($booking) {
                        StudioHelper::ensureLegacyBookingPaymentSeeded($user->id, $booking, $actor->name);
                    }
                }

                $hydrated = $this->hydrateInvoicePaymentState($invoice->fresh());
                $grandTotal = (float) ($invoice->grand_total ?? 0);
                $alreadyPaid = (float) ($hydrated->total_dp ?? 0);
                $remaining = max(0, $grandTotal - $alreadyPaid);

                if ($remaining > 0 || $alreadyPaid <= 0) {
                    Payment::create([
                        'user_id' => $user->id,
                        'booking_id' => $invoice->booking_id,
                        'invoice_id' => $invoice->id,
                        'amount' => $remaining > 0 ? $remaining : $grandTotal,
                        'payment_date' => Carbon::now('Asia/Jakarta')->toDateString(),
                        'method' => 'Transfer Bank',
                        'note' => 'Pelunasan Invoice',
                        'recorded_by' => $actor->name,
                    ]);
                }

                if ($invoice->booking_id) {
                    StudioHelper::syncPaymentsForBooking($user->id, (int) $invoice->booking_id, true);
                }

                $updated = $this->hydrateInvoicePaymentState($invoice->fresh());
                $invoice->total_dp = $updated->total_dp;
                $invoice->remaining_balance = $updated->remaining_balance;
                $invoice->payment_status = $updated->payment_status;
                $invoice->payments = $updated->payments;
                $invoice->save();
            });

            StudioHelper::logActivity(
                $user->id,
                'invoice_paid',
                'Invoice Dilunasi',
                "Invoice {$invoice->invoice_number} ditandai lunas oleh {$actor->name}",
                'fa-solid fa-check-double',
                'green',
                'Invoice',
                (string) $invoice->id,
                $actor->name
            );

            $invoice = $this->hydrateInvoicePaymentState($invoice->fresh());
            return response()->json([
                'success' => true,
                'invoice' => $invoice,
            ]);
        } catch (\Throwable $e) {
            Log::error('markPaid error: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function revertPaid(Request $request, $id)
    {
        $this->ensureSchemaReady();
        try {
            $actor = auth()->user();
            $user = $this->getUser();
            if (!$user || !$actor || $actor->isAdminCs() || $actor->isProduction()) {
                return response()->json(['success' => false, 'error' => 'Hanya Owner atau Finance yang dapat mengubah status pelunasan.'], 403);
            }

            $invoice = $this->findUserInvoice($user->id, $id);
            if (!$invoice) {
                return response()->json(['error' => 'Not found'], 404);
            }
            $this->authorize('update', $invoice);

            DB::transaction(function () use ($user, $invoice) {
                // Remove last pelunasan / last payment row
                $lastPayment = Payment::where('user_id', $user->id)
                    ->where(function ($q) use ($invoice) {
                        $q->where('invoice_id', $invoice->id);
                        if ($invoice->booking_id) {
                            $q->orWhere('booking_id', $invoice->booking_id);
                        }
                    })
                    ->orderByDesc('id')
                    ->first();
                if ($lastPayment) {
                    $lastPayment->delete();
                }

                if ($invoice->booking_id) {
                    StudioHelper::syncPaymentsForBooking($user->id, (int) $invoice->booking_id, true);
                }

                $updated = $this->hydrateInvoicePaymentState($invoice->fresh());
                $invoice->total_dp = $updated->total_dp;
                $invoice->remaining_balance = $updated->remaining_balance;
                $invoice->payment_status = $updated->payment_status;
                $invoice->payments = $updated->payments;
                $invoice->save();
            });

            $invoice = $this->hydrateInvoicePaymentState($invoice->fresh());
            $newStatus = $invoice->payment_status ?: 'Belum Dibayar';

            StudioHelper::logActivity(
                $user->id,
                'invoice_reverted',
                'Status Invoice Dikembalikan',
                "Status invoice {$invoice->invoice_number} dikembalikan menjadi {$newStatus}",
                'fa-solid fa-rotate-left',
                'orange',
                'Invoice',
                (string) $invoice->id,
                $actor->name
            );

            return response()->json([
                'success' => true,
                'invoice' => $invoice,
            ]);
        } catch (\Throwable $e) {
            Log::error('revertPaid error: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function recordPayment(Request $request, $id)
    {
        $this->ensureSchemaReady();
        try {
            $actor = auth()->user();
            $user = $this->getUser();
            if (!$user || !$actor || $actor->isAdminCs() || $actor->isProduction()) {
                return response()->json(['success' => false, 'error' => 'Hanya Owner atau Finance yang dapat mencatat pembayaran.'], 403);
            }

            $invoice = $this->findUserInvoice($user->id, $id);
            if (!$invoice) {
                return response()->json(['error' => 'Not found'], 404);
            }
            $this->authorize('update', $invoice);

            $amount = (float) $this->parseNumber($request->input('amount', 0));
            if ($amount <= 0) {
                return response()->json(['success' => false, 'error' => 'Nominal pembayaran harus lebih dari Rp 0.'], 422);
            }

            $date = $this->parseDate($request->input('date')) ?: Carbon::now('Asia/Jakarta')->toDateString();
            $method = strip_tags((string) $request->input('method', 'Transfer Bank'));
            $note = strip_tags((string) $request->input('note', 'Pembayaran Termin'));

            DB::transaction(function () use ($user, $actor, $invoice, $amount, $date, $method, $note) {
                if ($invoice->booking_id) {
                    $booking = Booking::where('user_id', $user->id)->find($invoice->booking_id);
                    if ($booking) {
                        StudioHelper::ensureLegacyBookingPaymentSeeded($user->id, $booking, $actor->name);
                    }
                }

                Payment::create([
                    'user_id' => $user->id,
                    'booking_id' => $invoice->booking_id,
                    'invoice_id' => $invoice->id,
                    'amount' => $amount,
                    'payment_date' => $date,
                    'method' => $method,
                    'note' => $note,
                    'recorded_by' => $actor->name,
                ]);

                if ($invoice->booking_id) {
                    StudioHelper::syncPaymentsForBooking($user->id, (int) $invoice->booking_id, true);
                }

                $updated = $this->hydrateInvoicePaymentState($invoice->fresh());
                $invoice->total_dp = $updated->total_dp;
                $invoice->remaining_balance = $updated->remaining_balance;
                $invoice->payment_status = $updated->payment_status;
                $invoice->payments = $updated->payments;
                $invoice->save();
            });

            StudioHelper::logActivity(
                $user->id,
                'invoice_payment_added',
                'Pembayaran Invoice Dicatat',
                "Mencatat pembayaran Rp " . number_format($amount, 0, ',', '.') . " untuk invoice {$invoice->invoice_number}",
                'fa-solid fa-money-bill-wave',
                'green',
                'Invoice',
                (string) $invoice->id,
                $actor->name
            );

            $invoice = $this->hydrateInvoicePaymentState($invoice->fresh());
            return response()->json([
                'success' => true,
                'invoice' => $invoice,
            ]);
        } catch (\Throwable $e) {
            Log::error('recordPayment error: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function deletePayment($id, $paymentId)
    {
        $this->ensureSchemaReady();
        try {
            $actor = auth()->user();
            $user = $this->getUser();
            if (!$user || !$actor || $actor->isAdminCs() || $actor->isProduction()) {
                return response()->json(['success' => false, 'error' => 'Hanya Owner atau Finance yang dapat menghapus pembayaran.'], 403);
            }

            $invoice = $this->findUserInvoice($user->id, $id);
            if (!$invoice) {
                return response()->json(['error' => 'Not found'], 404);
            }
            $this->authorize('update', $invoice);

            DB::transaction(function () use ($user, $invoice, $paymentId) {
                if (is_numeric($paymentId)) {
                    Payment::where('user_id', $user->id)->where('id', (int) $paymentId)->delete();
                } else {
                    $payments = is_array($invoice->payments) ? $invoice->payments : [];
                    $filtered = array_values(array_filter($payments, fn ($p) => ($p['id'] ?? null) !== $paymentId));
                    $invoice->payments = $filtered;
                    $invoice->save();
                }

                if ($invoice->booking_id) {
                    StudioHelper::syncPaymentsForBooking($user->id, (int) $invoice->booking_id, true);
                }

                $updated = $this->hydrateInvoicePaymentState($invoice->fresh());
                $invoice->total_dp = $updated->total_dp;
                $invoice->remaining_balance = $updated->remaining_balance;
                $invoice->payment_status = $updated->payment_status;
                $invoice->payments = $updated->payments;
                $invoice->save();
            });

            StudioHelper::logActivity(
                $user->id,
                'invoice_payment_deleted',
                'Riwayat Pembayaran Dihapus',
                "Menghapus riwayat pembayaran pada invoice {$invoice->invoice_number}",
                'fa-solid fa-trash',
                'red',
                'Invoice',
                (string) $invoice->id,
                $actor->name
            );

            return response()->json([
                'success' => true,
                'invoice' => $this->hydrateInvoicePaymentState($invoice->fresh()),
            ]);
        } catch (\Throwable $e) {
            Log::error('deletePayment error: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * SEC-05 & BUG-08 & RT-19: Public invoice page; validate UUID before querying uuid column.
     */
    public function showPublic($id)
    {
        $invoice = Invoice::where('public_token', $id)->first();
        if (!$invoice && Str::isUuid((string) $id)) {
            $invoice = Invoice::where('id', $id)->first();
        }
        if (!$invoice) {
            abort(404, 'Invoice tidak ditemukan');
        }

        $invoice = $this->hydrateInvoicePaymentState($invoice);
        $user = \App\Models\User::find($invoice->user_id);

        return view('invoice-public', compact('invoice', 'user'));
    }

    public function exportCsv()
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $invoices = Invoice::where('user_id', $user->id)->orderBy('created_at', 'desc')->get();
        $columns = ['No Invoice', 'Klien', 'WhatsApp', 'Tanggal Acara', 'Grand Total', 'Terbayar', 'Status', 'Dibuat'];

        $csv = "\xEF\xBB\xBF" . implode(',', $columns) . "\n";
        foreach ($invoices as $inv) {
            $inv = $this->hydrateInvoicePaymentState($inv);
            $eventDateStr = $inv->event_date ? Carbon::parse($inv->event_date)->format('Y-m-d') : '-';
            $createdStr = $inv->created_at ? Carbon::parse($inv->created_at)->timezone('Asia/Jakarta')->format('Y-m-d H:i') : '-';
            $row = [
                '"' . str_replace('"', '""', $inv->invoice_number) . '"',
                '"' . str_replace('"', '""', $inv->client_name ?: '') . '"',
                '"' . str_replace('"', '""', $inv->client_wa ?: '') . '"',
                $eventDateStr,
                (float) ($inv->grand_total ?? 0),
                (float) ($inv->total_dp ?? 0),
                '"' . str_replace('"', '""', $inv->payment_status ?: 'Belum Dibayar') . '"',
                $createdStr,
            ];
            $csv .= implode(',', $row) . "\n";
        }

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="invoices-penapict-' . date('Y-m-d') . '.csv"',
        ]);
    }

    public function duplicateInvoice(Request $request, $id)
    {
        $this->ensureSchemaReady();
        try {
            $user = $this->getUser();
            if (!$user) {
                return response()->json(['success' => false, 'error' => 'Unauthorized'], 401);
            }

            $source = Str::isUuid((string) $id)
                ? Invoice::where('user_id', $user->id)->where('id', $id)->first()
                : null;
            if (!$source) {
                return response()->json(['success' => false, 'error' => 'Invoice sumber tidak ditemukan'], 404);
            }
            $this->authorize('view', $source);

            $linkBooking = $request->boolean('link_booking', false);
            $linkedBookingId = null;
            if ($linkBooking) {
                $requestedBookingRef = $request->input('booking_id');
                if (!empty($requestedBookingRef)) {
                    $targetBooking = Booking::findForOwner($user->id, $requestedBookingRef);
                    if (!$targetBooking) {
                        return response()->json(['success' => false, 'error' => 'Booking yang dipilih tidak ditemukan.'], 422);
                    }
                    $linkedBookingId = $targetBooking->id;
                } elseif ($source->booking_id && Booking::where('user_id', $user->id)->where('id', $source->booking_id)->exists()) {
                    $linkedBookingId = $source->booking_id;
                }
            }

            $today = Carbon::now('Asia/Jakarta')->toDateString();
            $newNumber = $this->generateInvoiceNumberLocked($user->id, $today, $user->invoice_format);
            $newId = Str::uuid()->toString();

            $newInvoice = Invoice::create([
                'id' => $newId,
                'user_id' => $user->id,
                'booking_id' => $linkedBookingId,
                'invoice_number' => $newNumber,
                'invoice_date' => $today,
                'vendor_name' => $source->vendor_name ?: ($user->business_name ?? $user->name),
                'vendor_address' => $source->vendor_address,
                'client_name' => $source->client_name,
                'client_wa' => $source->client_wa,
                'client_address' => $source->client_address,
                'event_date' => $source->event_date,
                'termin_label' => $source->termin_label,
                'package_name' => $source->package_name,
                'package_price' => $source->package_price,
                'package_qty' => $source->package_qty,
                'discount' => $source->discount,
                'extra_packages' => $source->extra_packages ?: [],
                'addons' => $source->addons ?: [],
                'subtotal_package' => $source->subtotal_package,
                'total_addon' => $source->total_addon,
                'total_discount' => $source->total_discount,
                'grand_total' => $source->grand_total,
                'dp1_amount' => 0,
                'dp2_amount' => 0,
                'total_dp' => 0,
                'remaining_balance' => $source->grand_total,
                'payments' => [],
                'payment_status' => 'Belum Dibayar',
                'due_date' => $source->due_date,
                'bank_name' => $source->bank_name ?: ($user->bank_name ?: 'BCA'),
                'bank_account_number' => $source->bank_account_number ?: $user->bank_account_number,
                'bank_account_name' => $source->bank_account_name ?: $user->bank_account_name,
                'terms_and_conditions' => $source->terms_and_conditions,
                'theme' => $source->theme ?: 'theme-minimalist',
                'status' => 'saved',
            ]);

            StudioHelper::logActivity(
                $user->id,
                'invoice_duplicated',
                'Salinan Invoice Dibuat',
                "Menduplikasi invoice {$source->invoice_number} menjadi {$newNumber}",
                'fa-regular fa-copy',
                'blue',
                'Invoice',
                (string) $newInvoice->id,
                auth()->user()?->name
            );

            $count = Invoice::where('user_id', $user->id)->count();
            $newInvoice = $this->hydrateInvoicePaymentState($newInvoice);

            return response()->json([
                'success' => true,
                'invoice_number' => $newNumber,
                'invoice' => $newInvoice,
                'saved_count' => $count,
            ]);
        } catch (\Throwable $e) {
            Log::error('duplicateInvoice error: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function deleteInvoice($id)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false], 401);
        }

        $invoice = Str::isUuid((string) $id)
            ? Invoice::where('user_id', $user->id)->where('id', $id)->first()
            : null;
        if (!$invoice) {
            return response()->json(['success' => false, 'error' => 'Not found'], 404);
        }
        $this->authorize('delete', $invoice);

        $invNo = $invoice->invoice_number;
        $clientName = $invoice->client_name ?: '-';
        $invoice->delete();

        StudioHelper::markActivitySubjectDeleted($user->id, 'Invoice', (string) $id);
        StudioHelper::logActivity(
            $user->id,
            'invoice_deleted',
            'Invoice Dihapus',
            "Menghapus invoice {$invNo} ({$clientName})",
            'fa-regular fa-trash-can',
            'red',
            'Invoice',
            (string) $id,
            auth()->user()?->name
        );

        $count = Invoice::where('user_id', $user->id)->count();
        return response()->json(['success' => true, 'saved_count' => $count]);
    }

    public function saveBank(Request $request)
    {
        $this->ensureSchemaReady();
        try {
            $user = $this->getUser();
            if (!$user) {
                return response()->json(['error' => 'Unauthorized'], 401);
            }

            $user->bank_name = strip_tags((string) $request->input('bank_name', 'BCA'));
            $user->bank_account_number = strip_tags((string) $request->input('bank_account_number', ''));
            $user->bank_account_name = strip_tags((string) $request->input('bank_account_name', ''));
            $user->save();

            return response()->json(['success' => true]);
        } catch (\Throwable $e) {
            Log::error('saveBank error: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function saveTerms(Request $request)
    {
        $this->ensureSchemaReady();
        try {
            $user = $this->getUser();
            if (!$user) {
                return response()->json(['error' => 'Unauthorized'], 401);
            }

            $user->default_terms = $request->input('terms');
            $user->save();

            return response()->json(['success' => true]);
        } catch (\Throwable $e) {
            Log::error('saveTerms error: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function getSettings(Request $request)
    {
        $this->ensureSchemaReady();
        try {
            $user = $this->getUser();
            $targetDate = $this->parseDate($request->query('invoice_date')) ?: Carbon::now('Asia/Jakarta')->toDateString();

            if ($user) {
                $count = Invoice::where('user_id', $user->id)->count();
                $dpPct = (int) ($user->dp_percentage ?? 20);
                $pelunasanDays = (int) ($user->pelunasan_days ?? 7);
                $rescheduleMax = (int) ($user->reschedule_max ?? 1);
                $rescheduleDays = (int) ($user->reschedule_days ?? 60);
                $transportRule = $user->transport_rule ?: 'Gratis untuk area Kebumen & Purwokerto; di luar area tersebut dikenakan biaya transport & akomodasi sesuai jarak dan kesepakatan.';

                $defaultTerms = $user->default_terms;
                if (empty($defaultTerms)) {
                    $defaultTerms = [
                        "Pembayaran DP minimal {$dpPct}% wajib ditransfer untuk mengunci tanggal acara.",
                        "Pelunasan sisa tagihan maksimal dilakukan H-{$pelunasanDays} sebelum hari pelaksanaan.",
                        "Reschedule jadwal maksimal {$rescheduleMax}x dengan konfirmasi paling lambat H-{$rescheduleDays} sebelum acara.",
                        $transportRule,
                    ];
                }

                return response()->json([
                    'bank_name' => $user->bank_name ?: '',
                    'bank_account_number' => $user->bank_account_number ?: '',
                    'bank_account_name' => $user->bank_account_name ?: '',
                    'default_terms' => $defaultTerms,
                    'vendor_name' => $user->business_name ?: 'PENAPICT',
                    'business_name' => $user->business_name ?: 'PENAPICT',
                    'vendor_address' => $user->vendor_address ?: '',
                    'invoice_format' => $user->invoice_format ?: 'INV-{YYYY}{MM}-{SEQ3}',
                    'next_invoice_number' => $this->generateInvoiceNumberLocked($user->id, $targetDate, $user->invoice_format),
                    'dp_percentage' => $dpPct,
                    'pelunasan_days' => $pelunasanDays,
                    'reschedule_max' => $rescheduleMax,
                    'reschedule_days' => $rescheduleDays,
                    'transport_rule' => $transportRule,
                    'saved_count' => $count,
                ]);
            }

            return response()->json([
                'bank_name' => '',
                'bank_account_number' => '',
                'bank_account_name' => '',
                'default_terms' => [],
                'vendor_name' => 'PENAPICT',
                'vendor_address' => '',
                'invoice_format' => 'INV-{YYYY}{MM}-{SEQ3}',
                'next_invoice_number' => 'INV-' . Carbon::parse($targetDate, 'Asia/Jakarta')->format('Ym') . '-001',
                'saved_count' => 0,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * UI-07: Read packages from DB (StudioPackage + InvoicePackage) without seeding fake packages
     */
    public function getPackages()
    {
        try {
            $this->ensureSchemaReady();
            $user = $this->getUser();
            if (!$user) {
                return response()->json([]);
            }

            $studioPkgs = StudioPackage::where('user_id', $user->id)->orderBy('name')->get();
            $invPkgs = InvoicePackage::where('user_id', $user->id)->orderBy('created_at', 'desc')->get();

            $merged = [];
            $seenNames = [];

            foreach ($invPkgs as $ip) {
                $seenNames[strtolower($ip->name)] = true;
                $merged[] = [
                    'id' => $ip->id,
                    'uuid' => $ip->uuid,
                    'source' => 'invoice',
                    'name' => $ip->name,
                    'price' => (float) $ip->price,
                    'discount' => (float) ($ip->discount ?? 0),
                ];
            }

            foreach ($studioPkgs as $sp) {
                if (!isset($seenNames[strtolower($sp->name)])) {
                    $merged[] = [
                        'id' => 'studio-' . $sp->id,
                        'source' => 'studio',
                        'name' => $sp->name,
                        'price' => (float) $sp->price,
                        'discount' => 0,
                    ];
                }
            }

            return response()->json($merged);
        } catch (\Throwable $e) {
            Log::error('getPackages error: ' . $e->getMessage());
            return response()->json([]);
        }
    }

    public function savePackage(Request $request)
    {
        $this->ensureSchemaReady();
        try {
            $user = $this->getUser();
            if (!$user) {
                return response()->json(['success' => false], 401);
            }

            $name = strip_tags(trim((string) $request->input('name')));
            $price = (float) $this->parseNumber($request->input('price', 0));
            $discount = (float) $this->parseNumber($request->input('discount', 0));

            if ($name !== '') {
                $existing = InvoicePackage::where('user_id', $user->id)->where('name', $name)->first();
                if ($existing) {
                    $oldPrice = (float) $existing->price;
                    $existing->update(['price' => $price, 'discount' => $discount]);
                    StudioHelper::logPackageActivity(
                        $user->id,
                        'updated',
                        $name,
                        $price,
                        $oldPrice,
                        'InvoicePackage',
                        (string) $existing->id,
                        'Invoice'
                    );
                } else {
                    $created = InvoicePackage::create([
                        'user_id' => $user->id,
                        'name' => $name,
                        'price' => $price,
                        'discount' => $discount,
                    ]);
                    StudioHelper::logPackageActivity(
                        $user->id,
                        'created',
                        $name,
                        $price,
                        null,
                        'InvoicePackage',
                        (string) $created->id,
                        'Invoice'
                    );
                }
            }

            $extraPackages = $request->input('extra_packages', []);
            if (is_array($extraPackages)) {
                foreach ($extraPackages as $extra) {
                    $eName = strip_tags(trim((string) ($extra['name'] ?? '')));
                    if ($eName !== '') {
                        $ePrice = (float) $this->parseNumber($extra['price'] ?? 0);
                        $eDiscount = (float) $this->parseNumber($extra['discount'] ?? 0);
                        $existingExtra = InvoicePackage::where('user_id', $user->id)->where('name', $eName)->first();
                        if ($existingExtra) {
                            $oldExtraPrice = (float) $existingExtra->price;
                            $existingExtra->update(['price' => $ePrice, 'discount' => $eDiscount]);
                            StudioHelper::logPackageActivity(
                                $user->id,
                                'updated',
                                $eName,
                                $ePrice,
                                $oldExtraPrice,
                                'InvoicePackage',
                                (string) $existingExtra->id,
                                'Invoice'
                            );
                        } else {
                            $createdExtra = InvoicePackage::create([
                                'user_id' => $user->id,
                                'name' => $eName,
                                'price' => $ePrice,
                                'discount' => $eDiscount,
                            ]);
                            StudioHelper::logPackageActivity(
                                $user->id,
                                'created',
                                $eName,
                                $ePrice,
                                null,
                                'InvoicePackage',
                                (string) $createdExtra->id,
                                'Invoice'
                            );
                        }
                    }
                }
            }

            return response()->json(['success' => true, 'packages' => $this->getPackages()->original]);
        } catch (\Throwable $e) {
            Log::error('savePackage error: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function deletePackage($id)
    {
        $this->ensureSchemaReady();
        try {
            $user = $this->getUser();
            if (!$user) {
                return response()->json(['success' => false], 401);
            }

            $pkg = InvoicePackage::findForOwner($user->id, $id);
            if (!$pkg) {
                return response()->json(['success' => false, 'error' => 'Paket tidak ditemukan.'], 404);
            }
            $this->authorize('delete', $pkg);
            $pkgId = (string) $pkg->id;
            $pkgName = (string) $pkg->name;
            $pkgPrice = (float) $pkg->price;
            $pkg->delete();
            StudioHelper::logPackageActivity(
                $user->id,
                'deleted',
                $pkgName,
                $pkgPrice,
                null,
                'InvoicePackage',
                $pkgId,
                'Invoice'
            );
            return response()->json(['success' => true, 'packages' => $this->getPackages()->original]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function saveBusiness(Request $request)
    {
        $this->ensureSchemaReady();
        try {
            $user = $this->getUser();
            if (!$user) {
                return response()->json(['success' => false], 401);
            }

            if ($request->has('business_name')) {
                $user->business_name = strip_tags((string) $request->input('business_name'));
            }
            if ($request->has('vendor_address')) {
                $user->vendor_address = strip_tags((string) $request->input('vendor_address'));
            }
            $user->save();

            return response()->json(['success' => true]);
        } catch (\Throwable $e) {
            Log::error('saveBusiness error: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function saveFormat(Request $request)
    {
        $this->ensureSchemaReady();
        try {
            $user = $this->getUser();
            if (!$user) {
                return response()->json(['success' => false], 401);
            }

            if ($request->has('invoice_format')) {
                $user->invoice_format = strip_tags((string) $request->input('invoice_format'));
                $user->save();
            }

            return response()->json(['success' => true]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    protected function parseNumber($val)
    {
        if (is_numeric($val)) {
            return (float) $val;
        }
        if (empty($val)) {
            return 0;
        }
        $cleaned = preg_replace('/[^0-9.-]/', '', (string) $val);
        return is_numeric($cleaned) ? (float) $cleaned : 0;
    }

    protected function parseDate($val)
    {
        if (empty($val)) {
            return null;
        }
        try {
            return Carbon::parse($val)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }
}
