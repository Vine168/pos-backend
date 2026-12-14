<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Actions\Billing\StartSubscription;
use App\Actions\Tenants\CreateTenant;
use App\Data\NewTenant;
use App\Enums\BusinessType;
use App\Enums\OtpPurpose;
use App\Models\Plan;
use App\Models\User;
use App\Services\Otp\OneTimeCodes;
use App\Services\Otp\OtpException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Self sign-up: a verified phone number becomes the owner of a new shop, which then
 * goes through the setup wizard. Starts the free trial of `pos.signup_plan` if set.
 */
final readonly class SignUpOwner
{
    public function __construct(
        private OneTimeCodes $codes,
        private CreateTenant $createTenant,
        private StartSubscription $startSubscription,
    ) {}

    /**
     * @throws OtpException phone_taken | wrong_code
     */
    public function handle(string $name, string $phone, string $code, string $password, string $locale): User
    {
        if (User::query()->where('phone', $phone)->exists()) {
            throw new OtpException('phone_taken');
        }

        if (! $this->codes->verify($phone, OtpPurpose::Signup, $code)) {
            throw new OtpException('wrong_code');
        }

        return DB::transaction(function () use ($name, $phone, $password, $locale): User {
            $tenant = $this->createTenant->handle(new NewTenant(
                name: __('onboarding.default_shop_name', ['name' => $name], $locale),
                slug: 'shop-'.Str::lower(Str::random(10)),
                businessType: BusinessType::Cafe,
                modules: [],
                ownerName: $name,
                ownerEmail: null,
                ownerPassword: $password,
                branchName: __('onboarding.default_branch_name', [], $locale),
                ownerPhone: $phone,
                needsSetup: true,
            ));
            $tenant->update(['locale' => $locale]);

            $plan = Plan::query()->where('code', (string) config('pos.signup_plan'))->where('active', true)->first();
            if ($plan !== null) {
                $this->startSubscription->handle($tenant, $plan);
            }

            /** @var User $owner */
            $owner = $tenant->users()->firstOrFail();
            $owner->update(['locale' => $locale]);

            return $owner;
        });
    }
}
