<?php
#WorkflowNotifier.php
namespace App\Mail;

use App\Models\OperatingUnit;
use App\Models\User;
use App\Notifications\WorkflowDatabaseNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Throwable;

class WorkflowNotifier
{
    /**
     * Collect email addresses of active, approved Division Chiefs for an Operating Unit.
     *
     * @return array<int, string>
     */
    public static function divisionChiefEmails(OperatingUnit $operatingUnit): array
    {
        $operatingUnit->loadMissing('divisionChief');

        $emails = User::role('ou-head')
            ->where('operating_unit_id', $operatingUnit->id)
            ->where('is_active', true)
            ->where('approval_status', 'approved')
            ->pluck('email');

        $chief = $operatingUnit->divisionChief;
        if (self::isActiveApprovedUser($chief)) {
            $emails->push($chief->email);
        }

        return self::normalizeEmails($emails->all());
    }

    /**
     * Collect email addresses of active, approved encoders / reporting officer for an Operating Unit.
     *
     * @return array<int, string>
     */
    public static function encoderEmails(OperatingUnit $operatingUnit, ?User $extraUser = null): array
    {
        $operatingUnit->loadMissing('reportingOfficer');

        $emails = User::role('encoder')
            ->where('operating_unit_id', $operatingUnit->id)
            ->where('is_active', true)
            ->where('approval_status', 'approved')
            ->pluck('email');

        if (self::isActiveApprovedUser($operatingUnit->reportingOfficer)) {
            $emails->push($operatingUnit->reportingOfficer->email);
        }

        if (self::isActiveApprovedUser($extraUser)) {
            $emails->push($extraUser->email);
        }

        return self::normalizeEmails($emails->all());
    }

    /**
     * Collect email addresses of all active, approved OU Heads and Encoders across all units.
     *
     * @return array<int, string>
     */
    public static function allDivisionHeadsAndEncodersEmails(): array
    {
        $roleEmails = User::role(['ou-head', 'encoder'])
            ->where('is_active', true)
            ->where('approval_status', 'approved')
            ->pluck('email')
            ->all();

        $designatedUsers = OperatingUnit::where('is_active', true)
            ->with(['divisionChief', 'reportingOfficer'])
            ->get()
            ->flatMap(fn (OperatingUnit $ou): array => [
                self::isActiveApprovedUser($ou->divisionChief) ? $ou->divisionChief->email : null,
                self::isActiveApprovedUser($ou->reportingOfficer) ? $ou->reportingOfficer->email : null,
            ])
            ->all();

        return self::mergeRecipients($roleEmails, $designatedUsers);
    }

    /**
     * Collect email addresses of active, approved PMO Evaluators and Administrators.
     *
     * @return array<int, string>
     */
    public static function pmoReviewerEmails(): array
    {
        $emails = User::role(['evaluator', 'admin', 'superadmin'])
            ->where('is_active', true)
            ->where('approval_status', 'approved')
            ->pluck('email')
            ->all();

        return self::normalizeEmails($emails);
    }

    /**
     * Merge recipient email lists into a unique, non-empty list.
     *
     * @param  array<int, string|null>  ...$lists
     * @return array<int, string>
     */
    public static function mergeRecipients(array ...$lists): array
    {
        $merged = [];
        foreach ($lists as $list) {
            foreach ($list as $email) {
                $merged[] = $email;
            }
        }

        return self::normalizeEmails($merged);
    }

    /**
     * Dispatch a workflow alert mailable without letting transport failures interrupt the workflow request.
     *
     * @param  array<int, string>  $recipients
     */
    public static function send(array $recipients, WorkflowAlertMail $mail): void
    {
        $clean = self::normalizeEmails($recipients);
        if (empty($clean)) {
            return;
        }

        try {
            $mail->afterCommit();
            Mail::to($clean)->send($mail);
        } catch (Throwable $e) {
            report($e);
        }

        self::notifyInApp(
            recipients: $clean,
            eventKey: $mail->eventKey,
            title: $mail->heading,
            body: $mail->intro,
            actionUrl: $mail->actionUrl,
            actionLabel: $mail->actionLabel,
        );
    }

    /**
     * Persist an in-app database notification for active users matching the recipient emails.
     *
     * @param  array<int, string|null>  $recipients
     */
    public static function notifyInApp(
        array $recipients,
        string $eventKey,
        string $title,
        string $body,
        string $actionUrl,
        string $actionLabel = 'Open',
        ?string $tone = null,
    ): void {
        $clean = self::normalizeEmails($recipients);
        if (empty($clean)) {
            return;
        }

        try {
            if (! Schema::hasTable('notifications')) {
                return;
            }

            $users = User::query()
                ->whereIn('email', $clean)
                ->where('is_active', true)
                ->get();

            if ($users->isEmpty()) {
                return;
            }

            $resolvedTone = $tone ?? WorkflowDatabaseNotification::toneForEvent($eventKey);

            Notification::send(
                $users,
                new WorkflowDatabaseNotification(
                    eventKey: $eventKey,
                    title: $title,
                    body: $body,
                    actionUrl: $actionUrl,
                    actionLabel: $actionLabel,
                    tone: $resolvedTone,
                )
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    private static function isActiveApprovedUser(?User $user): bool
    {
        return $user !== null
            && $user->is_active
            && ($user->approval_status ?? 'approved') === 'approved'
            && ! empty($user->email);
    }

    /**
     * @param  array<int, string|null>  $emails
     * @return array<int, string>
     */
    private static function normalizeEmails(array $emails): array
    {
        return collect($emails)
            ->map(fn (?string $email): string => trim((string) $email))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
