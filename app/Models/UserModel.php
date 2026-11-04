<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class UserModel extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;
    use HasRoles;

    protected $table = 'users';

    protected $primaryKey = 'user_id';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'username',
        'name',
        'user_img',
        'email',
        'password',
        'user_phone',
        'user_role',
        'google_id',
        'facebook_id',
        'locked_at',
        'login_attempts',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    /**
     * An admin turned this account off: it can neither sign in nor be written to.
     */
    public function isDisabled(): bool
    {
        // Null on a model just created: the column's default has not been read back.
        return $this->user_status !== null && (int) $this->user_status === 0;
    }

    /** @return HasOne<CustomerSegmentModel, $this> */
    public function segment(): HasOne
    {
        return $this->hasOne(CustomerSegmentModel::class, 'user_id', 'user_id');
    }

    /** @return HasOne<WalletModel, $this> */
    public function wallet(): HasOne
    {
        return $this->hasOne(WalletModel::class, 'user_id', 'user_id');
    }

    public function lockAccount()
    {
        $this->save([
            'locked_at' => now(),
            'login_attempts' => 0,
        ]);
    }

    protected $castss = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    public static function getUsersingle($email)
    {
        return UserModel::where('email', '=', $email)->first();
    }

    /** @return HasMany<OrderModel, $this> */
    public function Order(): HasMany
    {
        return $this->hasMany(OrderModel::class, 'user_id', 'user_id');
    }

    /** @return BelongsTo<DeliveryInfoModel, $this> */
    public function Delivery(): BelongsTo
    {
        return $this->belongsTo(DeliveryInfoModel::class, 'info_id');
    }

    /** @return HasMany<NewsModel, $this> */
    public function News(): HasMany
    {
        return $this->hasMany(NewsModel::class, 'user_id');
    }
}
