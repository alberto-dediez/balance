<?php

declare(strict_types=1);

namespace App\Shared\Application\CommandBus;

use App\Assistant\Application\Conversation\ExpireStale\ExpireStaleAssistantWorkRequest;
use App\Assistant\Application\Conversation\Purge\PurgeConversationsRequest;
use App\Changelog\Application\Announcement\PublishScheduled\PublishScheduledAnnouncementsRequest;
use App\DataExchange\Application\Exportation\Purge\PurgeExpiredExportationsRequest;
use App\Library\Application\Media\RunBackup\RunMediaBackupRequest;
use App\Library\Application\Media\SyncStorage\SyncMediaStorageRequest;
use App\Library\Application\SystemBackup\Run\RunSystemBackupRequest;
use App\Security\Application\EmailLog\Purge\PurgeEmailLogsRequest;
use App\Security\Application\SignatureEnvelope\Expire\ExpireSignatureEnvelopesRequest;
use App\Security\Application\SignatureRequest\PurgeExpired\PurgeExpiredSignatureRequestsRequest;
use App\Shared\Application\Integration\Purge\PurgeIntegrationMessagesRequest;

/**
 * Hardcoded registry of commands that must be dispatched periodically.
 *
 * Add one {@see ScheduledCommand} per recurring task through its named
 * constructors, which defer the inner command to the message bus.
 */
class CommandSchedule
{
    /**
     * @return ScheduledCommand[]
     */
    public function commands(): array
    {
        return [
            ScheduledCommand::dailyAt(
                id: 'data-exchange:purge-expired-exports',
                command: new PurgeExpiredExportationsRequest(new \DateTimeImmutable('NOW')),
                time: '01:00',
            ),
            ScheduledCommand::dailyAt(
                id: 'security:purge-expired-signature-requests',
                command: new PurgeExpiredSignatureRequestsRequest(new \DateTimeImmutable('NOW')),
                time: '02:00',
            ),
            ScheduledCommand::dailyAt(
                id: 'security:expire-signature-envelopes',
                command: new ExpireSignatureEnvelopesRequest(new \DateTimeImmutable('NOW')),
                time: '02:10',
            ),
            ScheduledCommand::dailyAt(
                id: 'security:purge-email-logs',
                command: new PurgeEmailLogsRequest(new \DateTimeImmutable('NOW')),
                time: '03:00',
            ),
            ScheduledCommand::dailyAt(
                id: 'assistant:purge-conversations',
                command: new PurgeConversationsRequest(new \DateTimeImmutable('NOW')),
                time: '03:20',
            ),
            ScheduledCommand::dailyAt(
                id: 'shared:purge-integration-messages',
                command: new PurgeIntegrationMessagesRequest(new \DateTimeImmutable('NOW')),
                time: '03:40',
            ),
            ScheduledCommand::dailyAt(
                id: 'library:run-media-backup',
                command: new RunMediaBackupRequest(new \DateTimeImmutable('NOW')),
                time: '04:00',
            ),
            ScheduledCommand::dailyAt(
                id: 'library:run-system-backup',
                command: new RunSystemBackupRequest(new \DateTimeImmutable('NOW')),
                time: '04:30',
            ),
            ScheduledCommand::everyMinutes(
                id: 'assistant:expire-stale-work',
                command: new ExpireStaleAssistantWorkRequest(new \DateTimeImmutable('NOW')),
                minutes: 5,
            ),
            ScheduledCommand::everyMinutes(
                id: 'changelog:publish-scheduled-announcements',
                command: new PublishScheduledAnnouncementsRequest(new \DateTimeImmutable('NOW')),
                minutes: 5,
            ),
            ScheduledCommand::everyMinutes(
                id: 'library:sync-media-storage',
                command: new SyncMediaStorageRequest(new \DateTimeImmutable('NOW')),
                minutes: 5,
            ),
        ];
    }
}
