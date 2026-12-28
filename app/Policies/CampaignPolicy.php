<?php

namespace App\Policies;

use App\Models\Campaign;
use App\Models\User;

/**
 * Combines the permission with visibility: without "view all campaigns" only own and assigned campaigns count.
 *
 * Abilities carry the "Campaign" suffix on purpose. Spatie answers any ability that equals a permission name
 * (such as "view" or "delete") from the permission alone, which would skip the visibility check.
 */
class CampaignPolicy
{
    public function viewCampaign(User $user, Campaign $campaign): bool
    {
        return $this->allows($user, $campaign, 'view');
    }

    public function updateCampaign(User $user, Campaign $campaign): bool
    {
        return $this->allows($user, $campaign, 'edit');
    }

    public function deleteCampaign(User $user, Campaign $campaign): bool
    {
        return $this->allows($user, $campaign, 'delete');
    }

    public function startCampaign(User $user, Campaign $campaign): bool
    {
        return $this->allows($user, $campaign, 'start campaign');
    }

    public function pauseCampaign(User $user, Campaign $campaign): bool
    {
        return $this->allows($user, $campaign, 'pause campaign');
    }

    public function resumeCampaign(User $user, Campaign $campaign): bool
    {
        return $this->allows($user, $campaign, 'resume campaign');
    }

    public function cancelCampaign(User $user, Campaign $campaign): bool
    {
        return $this->allows($user, $campaign, 'cancel campaign');
    }

    public function retryCampaign(User $user, Campaign $campaign): bool
    {
        return $this->allows($user, $campaign, 'retry failed messages');
    }

    private function allows(User $user, Campaign $campaign, string $permission): bool
    {
        return $user->can($permission) && Campaign::query()->whereKey($campaign->id)->visibleTo($user)->exists();
    }
}
