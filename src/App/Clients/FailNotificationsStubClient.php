<?php
/**
 * Description of FailNotificationsStubClient.php
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Oleksandr Polosmak <o.polosmak@dotsplatform.com>
 */

namespace Dotsplatform\Notifications\Clients;


use Dotsplatform\Notifications\DTO\Request\AccountNotificationsRequestDTO;
use Dotsplatform\Notifications\DTO\AppTokenFormDTO;
use Dotsplatform\Notifications\DTO\PushNotificationsFiltersDTO;
use Dotsplatform\Notifications\DTO\CampaignFormDTO;
use Dotsplatform\Notifications\DTO\Response\PushNotificationsResponseList;
use Dotsplatform\Notifications\DTO\SendAppTokenPushNotificationDTO;
use Dotsplatform\Notifications\DTO\SendAppTokenUserPushNotificationDTO;
use Dotsplatform\Notifications\DTO\SendUserNotificationDTO;
use Dotsplatform\Notifications\DTO\SendUserPushNotificationDTO;
use Dotsplatform\Notifications\DTO\SendUsersNotifications;
use Dotsplatform\Notifications\DTO\SendUsersPushNotifications;
use Dotsplatform\Notifications\Entities\AppToken;
use Dotsplatform\Notifications\Entities\AppTokens;
use Dotsplatform\Notifications\Entities\CampaignStatistics;
use Dotsplatform\Notifications\Entities\NotificationsAccount;
use Dotsplatform\Notifications\Entities\Campaign;
use Dotsplatform\Notifications\Entities\Campaigns;
use Dotsplatform\Notifications\NotificationsClient;
use RuntimeException;

class FailNotificationsStubClient implements NotificationsClient
{
    public function storeAppToken(AppTokenFormDTO $dto): AppToken
    {
        throw new RuntimeException('Store App token error');
    }

    public function updateAppToken(string $id, AppTokenFormDTO $dto): void
    {
        // TODO: Implement updateAppToken() method.
    }

    public function findAppToken(string $id): ?AppToken
    {
        return null;
    }

    public function findAccount(string $id): ?NotificationsAccount
    {
        return null;
    }

    public function storeAccount(NotificationsAccount $account): void
    {
        // TODO: Implement storeAccount() method.
    }

    public function getAppTokenPushNotifications(PushNotificationsFiltersDTO $dto): PushNotificationsResponseList
    {
        return PushNotificationsResponseList::empty();
    }

    public function getAppTokenUnreadPushNotificationsCount(PushNotificationsFiltersDTO $dto): int
    {
        return 0;
    }

    public function getUserPushNotifications(
        string $accountId,
        string $userId,
        int $limit,
        int $offset,
    ): PushNotificationsResponseList {
        return PushNotificationsResponseList::empty();
    }

    public function getUserUnreadPushNotificationsCount(string $accountId, string $userId): int
    {
        return 0;
    }

    public function markUserPushNotificationsRead(string $accountId, string $userId): void
    {
    }

    public function getWebsiteCampaigns(string $accountId, ?string $cityId, ?string $lang): PushNotificationsResponseList
    {
        return PushNotificationsResponseList::empty();
    }

    public function getPushNotifications(PushNotificationsFiltersDTO $dto): PushNotificationsResponseList
    {
        return PushNotificationsResponseList::empty();
    }

    public function getAccountCampaigns(
        AccountNotificationsRequestDTO $dto,
    ): Campaigns {
        return Campaigns::empty();
    }

    public function createCampaign(CampaignFormDTO $dto): Campaign
    {
        throw new RuntimeException('Store NotificationsCampaign error');
    }

    public function updateCampaign(string $id, CampaignFormDTO $dto): void
    {
        // TODO: Implement updateNotificationsCampaign() method.
    }

    public function findCampaign(string $accountId, string $id): ?Campaign
    {
        return null;
    }

    public function sendUsersPushNotifications(string $account, SendUsersPushNotifications $list): void
    {
        // TODO: Implement sendUserPush() method.
    }

    public function sendUsersNotifications(string $account, SendUsersNotifications $list): void
    {
        // TODO: Implement sendUsersNotifications() method.
    }

    public function findUserAppTokenByTypes(string $userId, array $appTokenTypes): ?AppToken
    {
        return null;
    }

    public function getAccountAppTokensByIds(string $accountId, array $ids): AppTokens
    {
        return new AppTokens();
    }

    public function sendUserCourierPushNotification(SendUserPushNotificationDTO $dto): void
    {
        // TODO: Implement sendUserCourierPush() method.
    }

    public function sendUserNotification(SendUserNotificationDTO $dto): void
    {
        // TODO: Implement sendUserPushNotification() method.
    }

    public function trySendAppTokenUserPushNotification(SendAppTokenUserPushNotificationDTO $dto): bool
    {
        return false;
    }

    public function sendAppTokenUserPushNotification(SendAppTokenUserPushNotificationDTO $dto): void
    {
        // TODO: Implement sendAppTokenPushNotification() method.
    }

    public function sendAppTokenPushNotification(SendAppTokenPushNotificationDTO $dto): void
    {
        // TODO: Implement sendAppTokenPushNotification() method.
    }

    public function findStatisticsByCampaign(Campaign $campaign): ?CampaignStatistics
    {
        throw new RuntimeException('CampaignStatistics not found');
    }

    public function updateStatisticsForCampaign(Campaign $campaign): void
    {
        // TODO: Implement updateStatisticsForCampaign() method.
    }
}