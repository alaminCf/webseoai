<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Throwable;

class PaymentRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    private static bool $tableVerified = false;

    protected $fillable = [
        'organization_id',
        'user_id',
        'plan_id',
        'billing_cycle',
        'amount_usd',
        'amount_bdt',
        'payment_method',
        'receiver_number',
        'sender_bkash_number',
        'transaction_id',
        'note',
        'status',
        'admin_note',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'amount_usd' => 'float',
        'amount_bdt' => 'integer',
        'reviewed_at' => 'datetime',
    ];

    /**
     * Auto-bootstrap payment_requests table on shared hosting deployments where CLI migrations
     * are not executed automatically.
     */
    public static function ensureTableExists(): void
    {
        if (self::$tableVerified) {
            return;
        }

        try {
            if (!Schema::hasTable('payment_requests')) {
                Schema::create('payment_requests', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('organization_id')->index();
                    $table->unsignedBigInteger('user_id')->index();
                    $table->string('plan_id', 50);
                    $table->string('billing_cycle', 20)->default('monthly');
                    $table->decimal('amount_usd', 10, 2)->default(0);
                    $table->integer('amount_bdt')->default(0);
                    $table->string('payment_method', 30)->default('bkash');
                    $table->string('receiver_number', 30)->default('01610296460');
                    $table->string('sender_bkash_number', 30);
                    $table->string('transaction_id', 80)->index();
                    $table->text('note')->nullable();
                    $table->string('status', 20)->default('pending')->index();
                    $table->text('admin_note')->nullable();
                    $table->unsignedBigInteger('reviewed_by')->nullable();
                    $table->timestamp('reviewed_at')->nullable();
                    $table->timestamps();
                });
            }
            self::$tableVerified = true;
        } catch (Throwable) {
            // Let downstream query report error cleanly if DB is unavailable
        }
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function toApiArray(): array
    {
        $plans = config('saas.plans', []);
        $planMeta = $plans[$this->plan_id] ?? ['name' => ucfirst(str_replace('_', ' ', $this->plan_id))];

        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'organization_name' => $this->organization?->name,
            'current_plan' => $this->organization?->getEffectivePlanId(),
            'user_id' => $this->user_id,
            'user' => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'avatar_url' => $this->user->avatar_url,
            ] : null,
            'plan_id' => $this->plan_id,
            'plan_name' => $planMeta['name'] ?? $this->plan_id,
            'billing_cycle' => $this->billing_cycle,
            'amount_usd' => (float) $this->amount_usd,
            'amount_bdt' => (int) $this->amount_bdt,
            'payment_method' => $this->payment_method,
            'receiver_number' => $this->receiver_number,
            'sender_bkash_number' => $this->sender_bkash_number,
            'transaction_id' => $this->transaction_id,
            'note' => $this->note,
            'status' => $this->status,
            'admin_note' => $this->admin_note,
            'reviewer' => $this->reviewer ? [
                'id' => $this->reviewer->id,
                'name' => $this->reviewer->name,
                'email' => $this->reviewer->email,
            ] : null,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
