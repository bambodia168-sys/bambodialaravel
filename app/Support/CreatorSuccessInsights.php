<?php

namespace App\Support;

use App\Models\CreatorApplication;
use App\Models\MarketplaceListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Creator onboarding and publication insights; no moderation or profile updates. */
final class CreatorSuccessInsights
{
    private static function creators(): Builder
    {
        // Exclude administrators and inactive accounts from freelancer onboarding metrics.
        return User::query()->where('role', 'freelancer')->where('account_status', 'active');
    }

    private static function completeProfile(Builder $query): Builder
    {
        return $query->whereNotNull('headline')->whereRaw("TRIM(headline) <> ''")
            ->whereNotNull('biography')->whereRaw("TRIM(biography) <> ''");
    }

    public static function report(AdminDashboardFilters $filters): array
    {
        $creators=self::creators();
        $active=(clone $creators)->count();
        $complete=(clone $creators)->whereHas('creatorProfile', self::completeProfile(...));
        $listing=MarketplaceListing::query()->whereIn('user_id', self::creators()->select('id'));
        $applications=$filters->dated(CreatorApplication::query())->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')->pluck('total', 'status');
        $types=(clone $listing)->publiclyAvailable()->selectRaw('type, COUNT(*) as total')
            ->groupBy('type')->pluck('total','type');
        $total=(clone $complete)->count();
        $hasPublic=(clone $creators)->whereHas('publishedListings')->count();

        return [
            'active'=>$active,
            'verified'=>(clone $creators)->whereNotNull('email_verified_at')->count(),
            'profile_record'=>(clone $creators)->whereHas('creatorProfile')->count(),
            'profile_complete'=>$total,
            'public_profiles'=>(clone $creators)->whereHas('creatorProfile', fn (Builder $p) => $p->where('is_public', true))->count(),
            'creators_with_listings'=>$hasPublic,
            'creator_listing_share'=>$active ? 100*$hasPublic/$active : null,
            'drafts'=>(clone $listing)->whereIn('status',['draft','rejected'])->count(),
            'review'=>(clone $listing)->whereIn('status', MarketplaceManagement::REVIEW_STATUSES)->count(),
            'public_types'=>collect(['product','project','freelance','service'])->mapWithKeys(fn ($type) => [$type=>(int)($types[$type] ?? 0)])->all(),
            'applications'=>collect(['pending','approved','rejected'])->mapWithKeys(fn ($status) => [$status=>(int)($applications[$status] ?? 0)])->all(),
            'pending_total'=>CreatorApplication::query()->where('status','pending')->count(),
            'pending_older'=>CreatorApplication::query()->where('status','pending')->where('updated_at','<',now()->subDays(7))->count(),
        ];
    }

    public static function ownReadiness(User $creator): array
    {
        abort_unless($creator->isCreator(), 403);
        $profile=$creator->creatorProfile;
        $listings=MarketplaceListing::query()->where('user_id',$creator->id);
        $milestones=[
            ['label'=>'Verified email address','done'=>$creator->hasVerifiedEmail(),'route'=>'account.security','action'=>'Account security'],
            ['label'=>'Creator profile headline and biography','done'=>filled($profile?->headline) && filled($profile?->biography),'route'=>'studio.profile.edit','action'=>'Edit profile'],
            ['label'=>'First marketplace listing created','done'=>(clone $listings)->inCreatorStudio()->exists(),'route'=>'studio.listings','action'=>'Manage listings'],
            ['label'=>'First publicly available listing','done'=>(clone $listings)->publiclyAvailable()->exists(),'route'=>'studio.listings','action'=>'Review listing status'],
        ];
        $products=(clone $listings)->where('type','product')->whereIn('status',['draft','rejected',...MarketplaceManagement::REVIEW_STATUSES])
            ->latest()->orderByDesc('id')->limit(5)->get();
        $checks=ProductLaunchReadiness::inspect($products);
        $result=[];
        foreach ($products as $product) {
            $result[]=['title'=>$product->title,'state'=>$checks[$product->id]['state'],'blockers'=>$checks[$product->id]['blockers']];
        }

        return ['milestones'=>$milestones,'products'=>$result];
    }
}
