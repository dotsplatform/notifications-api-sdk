# Review — DEV-19022 HTTP timeout (branch `feature/DEV-19022-http-timeout`, base `main`)

No tag yet — the owner tags after review.

## Why
Since livesite PR #6140, scenario pushes and order event pushes call the notifications service from inside queued
jobs (`sendAppTokenUserPushNotification`). `NotificationsHttpClient` had no timeout, so a hung notifications service
kept the job busy until the 600 s queue timeout.

## What changed
- `NotificationsHttpClient::makeClient()` sets `connect_timeout` and `timeout`. Values come from
  `notifications-api-sdk.notifications-server.connect_timeout` / `.timeout`; defaults 2 s and 5 s. A missing,
  non-numeric, zero or negative value falls back to the default (Guzzle reads 0 as "no timeout"), so apps that
  published an older copy of the config get the timeouts without changing it.
- `src/config/notifications-api-sdk.php`: `connect_timeout` (`RESOURCES_NOTIFICATIONS_CONNECT_TIMEOUT`, 2) and
  `timeout` (`RESOURCES_NOTIFICATIONS_TIMEOUT`, 5), same env prefix as the host.
- `NotificationsApiServiceProvider`: `mergeConfigFrom()` merged the package config under `notifications-server`,
  while the clients read `notifications-api-sdk.*`, so the package defaults were never used. It now merges under
  `notifications-api-sdk`. Apps with a published config are not affected (their `notifications-server` array wins).
- `PushOpensHttpClient` is unchanged: it already has its own 2 s / 10 s constants.

## Why 5 s is safe
Every write endpoint of the notifications service (`users/push` batch, `users` batch, single user / app-token pushes,
courier push, campaign statistics update) only dispatches a job and answers 200. Reads are indexed lists and counts
(push history worst case measured ~30 ms after the Nov 2026 index hint). The batch endpoints send the whole list in
one request, so only the upload time of the body counts.

## Behaviour change
A timeout is a `GuzzleException`. Methods that already catch it log `Notifications API request failed` and return as
before. `updateCampaign()` and `updateStatisticsForCampaign()` do not catch, so they now throw after 5 s instead of
hanging (same as any other connection error before).

## Breaking changes
None. No interface changes.

## Checks
- The SDK has no test suite. Scratch script: default 5 / 2 s, string env values, 0 and non-numeric fall back;
  `sendAppTokenUserPushNotification()` against a local server that sleeps 30 s returns after 2.03 s with a timeout
  of 2 s and logs `cURL error 28`. 7/7 OK.
- The SDK's own phpstan 1.x crashes on PHP 8.5 (also on `main`); the sources pass phpstan 2.1 level 6.

## Performance
No database code. Bounds the worst-case time of each notifications call to 2 s connect + 5 s total.
