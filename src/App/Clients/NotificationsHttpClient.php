<?php
/**
 * Description of NotificationsHttpClient.php
 * @copyright Copyright (c) DOTSPLATFORM, LLC
 * @author    Oleksandr Polosmak <o.polosmak@dotsplatform.com>
 */

namespace Dotsplatform\Notifications\Clients;

use Dotsplatform\Notifications\DTO\Request\AccountNotificationsRequestDTO;
use Dotsplatform\Notifications\DTO\AppTokenFormDTO;
use Dotsplatform\Notifications\DTO\CampaignFormDTO;
use Dotsplatform\Notifications\DTO\PushNotificationsFiltersDTO;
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
use Dotsplatform\Notifications\Exceptions\NotificationsRequestException;
use Dotsplatform\Notifications\NotificationsClient;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\RequestOptions;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * The filters of a GET call go in the query string, never in a body: API Gateway answers a GET that has a body with
 * `Connection: close`, so the caller's next call to notifications paid a new TCP + TLS handshake (~15-25 ms). The
 * notifications service reads them the same way (FormRequest validation and $request->all() take the query string;
 * numbers arrive as strings, which its "int" rules and DTOs accept; a null filter is left out).
 */
class NotificationsHttpClient implements NotificationsClient
{
    private const INTERNAL_GATEWAY_TOKEN_HEADER = 'X-Internal-Gateway-Token';

    private const string REQUEST_FAILURE_LOG_MESSAGE = 'Notifications API request failed';
    private const int LOGGED_RESPONSE_BODY_MAX_LENGTH = 2000;

    private const string CONNECT_TIMEOUT_CONFIG_KEY = 'notifications-api-sdk.notifications-server.connect_timeout';
    private const string TIMEOUT_CONFIG_KEY = 'notifications-api-sdk.notifications-server.timeout';
    private const float DEFAULT_CONNECT_TIMEOUT_SECONDS = 2.0;
    private const float DEFAULT_TIMEOUT_SECONDS = 5.0;

    private const string FIND_ACCOUNT_URL_TEMPLATE = '/api/accounts/%s';
    private const string STORE_ACCOUNT_URL_TEMPLATE = '/api/accounts';
    private const string ACCOUNT_NOTIFICATIONS_CAMPAIGNS_URL_TEMPLATE = '/api/accounts/%s/campaigns';
    private const string FIND_CAMPAIGN_STATISTICS_URL_TEMPLATE = '/api/accounts/%s/campaigns/%s/statistics';
    private const string UPDATE_CAMPAIGN_STATISTICS_URL_TEMPLATE = '/api/accounts/%s/campaigns/%s/statistics';
    private const string CREATE_NOTIFICATIONS_CAMPAIGNS_URL_TEMPLATE = '/api/accounts/%s/campaigns';
    private const string UPDATE_NOTIFICATIONS_CAMPAIGN_URL_TEMPLATE = '/api/accounts/%s/campaigns/%s';
    private const string FIND_NOTIFICATIONS_CAMPAIGN_URL_TEMPLATE = '/api/accounts/%s/campaigns/%s';
    private const string SEND_USERS_PUSH_NOTIFICATIONS_URL_TEMPLATE = '/api/accounts/%s/notifications/users/push';
    private const string SEND_USERS_NOTIFICATIONS_URL_TEMPLATE = '/api/accounts/%s/notifications/users';
    private const string SEND_USER_COURIER_PUSH_NOTIFICATION_URL_TEMPLATE = '/api/accounts/%s/notifications/users/%s/couriers/push';
    private const string SEND_USER_NOTIFICATION_URL_TEMPLATE = '/api/accounts/%s/notifications/users/%s';
    private const string SEND_APP_TOKEN_USER_PUSH_NOTIFICATION_ULR_TEMPLATE = '/api/accounts/%s/notifications/app-tokens/%s/users/%s/push';
    private const string SEND_APP_TOKEN_PUSH_NOTIFICATION_ULR_TEMPLATE = '/api/accounts/%s/notifications/app-tokens/%s/push';
    private const string INDEX_APP_TOKEN_UNREAD_PUSH_NOTIFICATIONS_COUNT_URL_TEMPLATE = '/api/accounts/%s/app-tokens/%s/notifications/push/unread/count';
    private const string INDEX_APP_TOKEN_PUSH_NOTIFICATIONS_URL_TEMPLATE = '/api/accounts/%s/app-tokens/%s/notifications/push';
    private const string INDEX_PUSH_NOTIFICATIONS_URL_TEMPLATE = '/api/accounts/%s/notifications/push';
    private const string INDEX_USER_PUSH_NOTIFICATIONS_URL_TEMPLATE = '/api/accounts/%s/users/%s/notifications/push';
    private const string USER_UNREAD_PUSH_NOTIFICATIONS_COUNT_URL_TEMPLATE = '/api/accounts/%s/users/%s/notifications/push/unread/count';
    private const string MARK_USER_PUSH_NOTIFICATIONS_READ_URL_TEMPLATE = '/api/accounts/%s/users/%s/notifications/push/read';
    private const string INDEX_WEBSITE_CAMPAIGNS_URL_TEMPLATE = '/api/accounts/%s/campaigns/website';
    private const string STORE_APP_TOKEN_URL_TEMPLATE = '/api/accounts/%s/app-tokens';
    private const string SHOW_APP_TOKEN_URL_TEMPLATE = '/api/app-tokens/%s';
    private const string SHOW_USER_APP_TOKEN_BY_TYPES_URL_TEMPLATE = '/api/app-tokens/users/%s';
    private const string UPDATE_APP_TOKEN_URL_TEMPLATE = '/api/accounts/%s/app-tokens/%s';
    private const string SEARCH_ACCOUNT_APP_TOKENS_URL_TEMPLATE = '/api/accounts/%s/app-tokens/search';

    public function storeAppToken(AppTokenFormDTO $dto): AppToken
    {
        $url = sprintf(self::STORE_APP_TOKEN_URL_TEMPLATE, $dto->getAccountId());
        try {
            $data = $this->decodeResponse(
                $this->makeClient()->post($url, ['json' => $dto->toArray()]),
            );
        } catch (GuzzleException) {
            $data = [];
        }

        return AppToken::fromArray($data);
    }

    public function updateAppToken(string $id, AppTokenFormDTO $dto): void
    {
        $url = sprintf(self::UPDATE_APP_TOKEN_URL_TEMPLATE, $dto->getAccountId(), $id);
        try {
            $this->makeClient()->put($url, ['json' => $dto->toArray()]);
        } catch (GuzzleException $exception) {
            $this->logRequestFailure($url, $exception);
        }
    }

    public function findAppToken(string $id): ?AppToken
    {
        $url = sprintf(self::SHOW_APP_TOKEN_URL_TEMPLATE, $id);
        try {
            $data = $this->decodeResponse(
                $this->makeClient()->get($url),
            );
            if (empty($data)) {
                return null;
            }
        } catch (GuzzleException) {
            return null;
        }

        return AppToken::fromArray($data);
    }

    public function findUserAppTokenByTypes(string $userId, array $appTokenTypes): ?AppToken
    {
        $url = sprintf(self::SHOW_USER_APP_TOKEN_BY_TYPES_URL_TEMPLATE, $userId);
        try {
            $data = $this->decodeResponse(
                $this->makeClient()->get($url, ['query' => ['appTokenTypes' => $appTokenTypes]]),
            );
            if (empty($data)) {
                return null;
            }
        } catch (GuzzleException) {
            return null;
        }

        return AppToken::fromArray($data);
    }

    public function getAccountAppTokensByIds(string $accountId, array $ids): AppTokens
    {
        if (empty($ids)) {
            return new AppTokens();
        }

        $url = sprintf(self::SEARCH_ACCOUNT_APP_TOKENS_URL_TEMPLATE, $accountId);
        $data = $this->decodeResponse(
            $this->makeClient()->post($url, ['json' => ['ids' => array_values($ids)]]),
        );

        return AppTokens::fromArray($data);
    }

    public function findAccount(string $id): ?NotificationsAccount
    {
        $url = sprintf(self::FIND_ACCOUNT_URL_TEMPLATE, $id);
        try {
            $data = $this->decodeResponse(
                $this->makeClient()->get($url),
            );
            if (empty($data)) {
                return null;
            }
        } catch (GuzzleException) {
            return null;
        }

        return NotificationsAccount::fromArray($data);
    }

    public function storeAccount(NotificationsAccount $account): void
    {
        try {
            $this->makeClient()->post(self::STORE_ACCOUNT_URL_TEMPLATE, ['json' => $account->toArray()]);
        } catch (GuzzleException $exception) {
            $this->logRequestFailure(self::STORE_ACCOUNT_URL_TEMPLATE, $exception);
        }
    }

    public function sendUsersPushNotifications(string $account, SendUsersPushNotifications $list): void
    {
        $url = sprintf(self::SEND_USERS_PUSH_NOTIFICATIONS_URL_TEMPLATE, $account);
        try {
            $this->makeClient()->post($url, ['json' => ['items' => $list->toRequestData()]]);
        } catch (GuzzleException $exception) {
            $this->logRequestFailure($url, $exception);
        }
    }

    public function sendUsersNotifications(string $account, SendUsersNotifications $list): void
    {
        $url = sprintf(self::SEND_USERS_NOTIFICATIONS_URL_TEMPLATE, $account);
        try {
            $this->makeClient()->post($url, ['json' => ['items' => $list->toRequestData()]]);
        } catch (GuzzleException $exception) {
            $this->logRequestFailure($url, $exception);
        }
    }

    public function sendUserCourierPushNotification(SendUserPushNotificationDTO $dto): void
    {
        $url = sprintf(
            self::SEND_USER_COURIER_PUSH_NOTIFICATION_URL_TEMPLATE,
            $dto->getAccountId(),
            $dto->getUserId(),
        );
        try {
            $this->makeClient()->post($url, ['json' => $dto->getPushNotificationData()->toArray()]);
        } catch (GuzzleException $exception) {
            $this->logRequestFailure($url, $exception);
        }
    }

    public function sendUserNotification(SendUserNotificationDTO $dto): void
    {
        $url = sprintf(
            self::SEND_USER_NOTIFICATION_URL_TEMPLATE,
            $dto->getAccountId(),
            $dto->getUserId(),
        );
        try {
            $this->makeClient()->post($url, ['json' => $dto->toArray()]);
        } catch (GuzzleException $exception) {
            $this->logRequestFailure($url, $exception);
        }
    }

    public function sendAppTokenPushNotification(SendAppTokenPushNotificationDTO $dto): void
    {
        $url = sprintf(
            self::SEND_APP_TOKEN_PUSH_NOTIFICATION_ULR_TEMPLATE,
            $dto->getAccountId(),
            $dto->getAppTokenId(),
        );
        try {
            $this->makeClient()->post($url, ['json' => $dto->getPushNotificationData()->toArray()]);
        } catch (GuzzleException $exception) {
            $this->logRequestFailure($url, $exception);
        }
    }

    public function sendAppTokenUserPushNotification(SendAppTokenUserPushNotificationDTO $dto): void
    {
        $url = sprintf(
            self::SEND_APP_TOKEN_USER_PUSH_NOTIFICATION_ULR_TEMPLATE,
            $dto->getAccountId(),
            $dto->getAppTokenId(),
            $dto->getUserId(),
        );
        try {
            $this->makeClient()->post($url, ['json' => $dto->getPushNotificationData()->toArray()]);
        } catch (GuzzleException $exception) {
            $this->logRequestFailure($url, $exception);
        }
    }

    public function trySendAppTokenUserPushNotification(SendAppTokenUserPushNotificationDTO $dto): bool
    {
        $url = sprintf(
            self::SEND_APP_TOKEN_USER_PUSH_NOTIFICATION_ULR_TEMPLATE,
            $dto->getAccountId(),
            $dto->getAppTokenId(),
            $dto->getUserId(),
        );
        try {
            $this->makeClient()->post($url, ['json' => $dto->getPushNotificationData()->toArray()]);

            return true;
        } catch (GuzzleException $exception) {
            $this->logRequestFailure($url, $exception);

            return false;
        }
    }

    public function getAppTokenPushNotifications(PushNotificationsFiltersDTO $dto): PushNotificationsResponseList
    {
        $appTokenId = $dto->getAppTokenId();
        if (is_null($appTokenId)) {
            throw new InvalidArgumentException('AppTokenId cannot be null.');
        }

        $url = sprintf(
            self::INDEX_APP_TOKEN_PUSH_NOTIFICATIONS_URL_TEMPLATE,
            $dto->getAccountId(),
            $appTokenId,
        );
        try {
            $data = $this->decodeResponse(
                $this->makeClient()->get($url, ['query' => $dto->toArray()]),
            );
        } catch (GuzzleException) {
            $data = [];
        }

        return PushNotificationsResponseList::fromArray($data);
    }

    public function getAppTokenUnreadPushNotificationsCount(PushNotificationsFiltersDTO $dto): int
    {
        $appTokenId = $dto->getAppTokenId();
        if (is_null($appTokenId)) {
            throw new InvalidArgumentException('AppTokenId cannot be null.');
        }

        $url = sprintf(self::INDEX_APP_TOKEN_UNREAD_PUSH_NOTIFICATIONS_COUNT_URL_TEMPLATE,
            $dto->getAccountId(),
            $appTokenId,
        );
        try {
            $data = $this->decodeResponse(
                $this->makeClient()->get($url, ['query' => $dto->toArray()]),
            );
            if (empty($data)) {
                return 0;
            }
        } catch (GuzzleException) {
            return 0;
        }

        return $data['count'] ?? 0;
    }

    public function getUserPushNotifications(
        string $accountId,
        string $userId,
        int $limit,
        int $offset,
    ): PushNotificationsResponseList {
        $url = sprintf(self::INDEX_USER_PUSH_NOTIFICATIONS_URL_TEMPLATE, $accountId, $userId);
        try {
            $data = $this->decodeResponse(
                $this->makeClient()->get($url, ['query' => ['limit' => $limit, 'offset' => $offset]]),
            );
        } catch (GuzzleException) {
            $data = [];
        }

        return PushNotificationsResponseList::fromArray($data);
    }

    public function getUserUnreadPushNotificationsCount(string $accountId, string $userId): int
    {
        $url = sprintf(self::USER_UNREAD_PUSH_NOTIFICATIONS_COUNT_URL_TEMPLATE, $accountId, $userId);
        try {
            $data = $this->decodeResponse($this->makeClient()->get($url));
        } catch (GuzzleException) {
            return 0;
        }

        return (int) ($data['count'] ?? 0);
    }

    public function markUserPushNotificationsRead(string $accountId, string $userId): void
    {
        $url = sprintf(self::MARK_USER_PUSH_NOTIFICATIONS_READ_URL_TEMPLATE, $accountId, $userId);
        try {
            $this->makeClient()->post($url);
        } catch (GuzzleException $exception) {
            throw new NotificationsRequestException($exception->getMessage(), $exception->getCode(), $exception);
        }
    }

    public function getWebsiteCampaigns(string $accountId, ?string $cityId, ?string $lang): PushNotificationsResponseList
    {
        $url = sprintf(self::INDEX_WEBSITE_CAMPAIGNS_URL_TEMPLATE, $accountId);
        $query = array_filter([
            'cityId' => $cityId,
            'lang' => $lang,
        ]);
        try {
            $data = $this->decodeResponse($this->makeClient()->get($url, ['query' => $query]));
        } catch (GuzzleException) {
            $data = [];
        }

        return PushNotificationsResponseList::fromArray($data);
    }

    public function getPushNotifications(PushNotificationsFiltersDTO $dto): PushNotificationsResponseList
    {
        $url = sprintf(
            self::INDEX_PUSH_NOTIFICATIONS_URL_TEMPLATE,
            $dto->getAccountId(),
        );
        try {
            $data = $this->decodeResponse(
                $this->makeClient()->get($url, ['query' => $dto->toArray()]),
            );
        } catch (GuzzleException) {
            $data = [];
        }

        return PushNotificationsResponseList::fromArray($data);
    }

    public function getAccountCampaigns(
        AccountNotificationsRequestDTO $dto,
    ): Campaigns {
        $url = sprintf(self::ACCOUNT_NOTIFICATIONS_CAMPAIGNS_URL_TEMPLATE, $dto->getAccountId());
        try {
            $data = $this->decodeResponse($this->makeClient()->get($url, [
                'query' => $dto->toArray(),
            ]));
        } catch (GuzzleException) {
            $data = [];
        }

        return Campaigns::fromArray($data);
    }

    public function createCampaign(CampaignFormDTO $dto): Campaign
    {
        $url = sprintf(self::CREATE_NOTIFICATIONS_CAMPAIGNS_URL_TEMPLATE, $dto->getAccountId());
        try {
            $data = $this->decodeResponse(
                $this->makeClient()->post($url, ['json' => $dto->toArray()]),
            );

        } catch (GuzzleException) {
            throw new RuntimeException('Create notifications campaign error');
        }
        return Campaign::fromArray($data);
    }

    public function updateCampaign(string $id, CampaignFormDTO $dto): void
    {
        $url = sprintf(self::UPDATE_NOTIFICATIONS_CAMPAIGN_URL_TEMPLATE, $dto->getAccountId(), $id);
        $this->makeClient()->put($url, ['json' => $dto->toArray()]);
    }

    public function findCampaign(string $accountId, string $id): ?Campaign
    {
        $url = sprintf(self::FIND_NOTIFICATIONS_CAMPAIGN_URL_TEMPLATE, $accountId, $id);
        try {
            $data = $this->decodeResponse(
                $this->makeClient()->get($url),
            );
            if (empty($data)) {
                return null;
            }
        } catch (GuzzleException) {
            return null;
        }

        return Campaign::fromArray($data);
    }

    public function findStatisticsByCampaign(Campaign $campaign): ?CampaignStatistics
    {
        $url = sprintf(self::FIND_CAMPAIGN_STATISTICS_URL_TEMPLATE, $campaign->getAccountId(), $campaign->getId());
        try {
            $data = $this->decodeResponse($this->makeClient()->get($url));
            if (empty($data)) {
                return null;
            }
        } catch (GuzzleException) {
            return null;
        }

        return CampaignStatistics::fromArray($data);
    }

    public function updateStatisticsForCampaign(Campaign $campaign): void
    {
        $url = sprintf(self::UPDATE_CAMPAIGN_STATISTICS_URL_TEMPLATE, $campaign->getAccountId(), $campaign->getId());
        $this->makeClient()->put($url);
    }

    private function getInternalGatewayToken(): string
    {
        $token = config('notifications-api-sdk.notifications-server.token');
        if (!is_string($token)) {
            return '';
        }

        return $token;
    }

    private function getConnectTimeoutSeconds(): float
    {
        return $this->resolveTimeoutSeconds(
            self::CONNECT_TIMEOUT_CONFIG_KEY,
            self::DEFAULT_CONNECT_TIMEOUT_SECONDS,
        );
    }

    private function getTimeoutSeconds(): float
    {
        return $this->resolveTimeoutSeconds(
            self::TIMEOUT_CONFIG_KEY,
            self::DEFAULT_TIMEOUT_SECONDS,
        );
    }

    /**
     * Apps that published an older copy of the config have no timeout keys, so the default applies.
     * Zero or a negative value is not accepted: Guzzle reads 0 as "wait forever".
     */
    private function resolveTimeoutSeconds(string $configKey, float $defaultSeconds): float
    {
        $configuredSeconds = config($configKey);
        if (! is_numeric($configuredSeconds)) {
            return $defaultSeconds;
        }

        $timeoutSeconds = (float) $configuredSeconds;
        if ($timeoutSeconds <= 0) {
            return $defaultSeconds;
        }

        return $timeoutSeconds;
    }

    protected function makeClient(): GuzzleClient
    {
        return new GuzzleClient(
            [
                'base_uri' => config('notifications-api-sdk.notifications-server.host'),
                RequestOptions::CONNECT_TIMEOUT => $this->getConnectTimeoutSeconds(),
                RequestOptions::TIMEOUT => $this->getTimeoutSeconds(),
                'headers' => [
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    self::INTERNAL_GATEWAY_TOKEN_HEADER => $this->getInternalGatewayToken(),
                ],
            ]
        );
    }

    private function logRequestFailure(string $url, GuzzleException $exception): void
    {
        Log::error(self::REQUEST_FAILURE_LOG_MESSAGE, [
            'url' => $url,
            'status' => $this->resolveResponseStatus($exception),
            'response' => $this->resolveResponseBody($exception),
            'message' => $exception->getMessage(),
        ]);
    }

    private function resolveResponseStatus(GuzzleException $exception): ?int
    {
        if (!$exception instanceof RequestException) {
            return null;
        }

        $response = $exception->getResponse();
        if ($response === null) {
            return null;
        }

        return $response->getStatusCode();
    }

    private function resolveResponseBody(GuzzleException $exception): ?string
    {
        if (!$exception instanceof RequestException) {
            return null;
        }

        $response = $exception->getResponse();
        if ($response === null) {
            return null;
        }

        $responseBody = (string)$response->getBody();

        return mb_substr($responseBody, 0, self::LOGGED_RESPONSE_BODY_MAX_LENGTH);
    }

    private function decodeResponse(ResponseInterface $response): array
    {
        $responseBody = (string)$response->getBody();
        $data = json_decode($responseBody, true);
        if (!$data) {
            return [];
        }
        return $data;
    }
}
