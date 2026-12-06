<?php

namespace App\Support\Events;

final class EventType
{
    public const AUTH_PLAYER_REGISTERED = 'auth.player.registered';
    public const AUTH_PLAYER_LOGIN = 'auth.player.login';
    public const AUTH_ADMIN_REGISTERED = 'auth.admin.registered';
    public const AUTH_ADMIN_LOGIN = 'auth.admin.login';

    public const OTP_ADMIN_REQUESTED = 'otp.admin.requested';
    public const OTP_ADMIN_VERIFIED = 'otp.admin.verified';
    public const OTP_ADMIN_RESEND_REQUESTED = 'otp.admin.resend_requested';
    public const OTP_PLAYER_REQUESTED = 'otp.player.requested';
    public const OTP_PLAYER_VERIFIED = 'otp.player.verified';
    public const OTP_PLAYER_RESEND_REQUESTED = 'otp.player.resend_requested';

    public const EMAIL_MAILER_RESOLVE_FALLBACK = 'email.mailer_resolve_fallback';
    public const EMAIL_MAILER_RESOLVE_RESEND = 'email.mailer_resolve_resend';
    public const EMAIL_ADMIN_REGISTRATION_OTP_SENT = 'email.admin_registration_otp_sent';
    public const EMAIL_PLAYER_REGISTRATION_OTP_SENT = 'email.player_registration_otp_sent';
    public const EMAIL_PLAYER_PASSWORD_RESET_OTP_SENT = 'email.player_password_reset_otp_sent';
    public const EMAIL_PROVIDER_ERROR = 'email.provider_error';
    public const SECURITY_SETTINGS_UPDATED = 'security.settings.updated';

    public const TRANSACTION_DEPOSIT_INITIATED = 'transaction.deposit_initiated';
    public const TRANSACTION_WITHDRAWAL_INITIATED = 'transaction.withdrawal_initiated';
    public const TRANSACTION_WITHDRAWAL_FAILED_INSUFFICIENT_FUNDS = 'transaction.withdrawal.failed_insufficient_funds';
    public const WITHDRAWAL_REQUEST_CREATED = 'withdrawal.request.created';
    public const WITHDRAWAL_REQUEST_APPROVED_MANUAL = 'withdrawal.request.approved_manual';
    public const WITHDRAWAL_REQUEST_REJECTED = 'withdrawal.request.rejected';
    public const WITHDRAWAL_REQUEST_PROCESSING_STARTED = 'withdrawal.request.processing_started';
    public const WITHDRAWAL_REQUEST_PROCESSING_SKIPPED = 'withdrawal.request.processing_skipped';
    public const WITHDRAWAL_REQUEST_CONFIRMED = 'withdrawal.request.confirmed';
    public const WITHDRAWAL_REQUEST_FAILED = 'withdrawal.request.failed';
    public const WITHDRAWAL_REQUEST_REFUND_ISSUED = 'withdrawal.request.refund_issued';
    public const WITHDRAWAL_REQUEST_WEBHOOK_CONFIRMED = 'withdrawal.request.webhook_confirmed';
    public const WITHDRAWAL_REQUEST_WEBHOOK_FAILED = 'withdrawal.request.webhook_failed';
    public const LEDGER_ENTRY_CREATED = 'ledger.entry.created';

    public const GAME_LAUNCH_INITIATED = 'game.launch.initiated';
    public const GAME_LAUNCH_SUCCESS = 'game.launch.success';
    public const GAME_LAUNCH_FAILED = 'game.launch.failed';
    public const GAME_LAUNCH_PROVIDER_FAILURE = 'game.launch.provider_failure';
    public const GAME_LAUNCH_RUNTIME_FAILURE = 'game.launch.runtime_failure';

    public const SLOTEGRATOR_WEBHOOK_FAILED = 'slotegrator.webhook.failed';
    public const SLOTEGRATOR_BET_PROCESSED = 'slotegrator.bet.processed';
    public const SLOTEGRATOR_BET_FAILED = 'slotegrator.bet.failed';
    public const SLOTEGRATOR_WIN_PROCESSED = 'slotegrator.win.processed';
    public const SLOTEGRATOR_WIN_FAILED = 'slotegrator.win.failed';
    public const SLOTEGRATOR_REFUND_PROCESSED = 'slotegrator.refund.processed';
    public const SLOTEGRATOR_REFUND_FAILED = 'slotegrator.refund.failed';
    public const SLOTEGRATOR_ROLLBACK_PROCESSED = 'slotegrator.rollback.processed';
    public const SLOTEGRATOR_ROLLBACK_FAILED = 'slotegrator.rollback.failed';
    public const CPAY_ACCOUNT_WALLETS_REFRESHED = 'cpay.account_wallets.refreshed';
    public const FRONTEND_TRACKING_BOOTSTRAPPED = 'frontend.tracking.bootstrapped';

    public static function all(): array
    {
        return [
            self::AUTH_PLAYER_REGISTERED,
            self::AUTH_PLAYER_LOGIN,
            self::AUTH_ADMIN_REGISTERED,
            self::AUTH_ADMIN_LOGIN,
            self::OTP_ADMIN_REQUESTED,
            self::OTP_ADMIN_VERIFIED,
            self::OTP_ADMIN_RESEND_REQUESTED,
            self::OTP_PLAYER_REQUESTED,
            self::OTP_PLAYER_VERIFIED,
            self::OTP_PLAYER_RESEND_REQUESTED,
            self::EMAIL_MAILER_RESOLVE_FALLBACK,
            self::EMAIL_MAILER_RESOLVE_RESEND,
            self::EMAIL_ADMIN_REGISTRATION_OTP_SENT,
            self::EMAIL_PLAYER_REGISTRATION_OTP_SENT,
            self::EMAIL_PLAYER_PASSWORD_RESET_OTP_SENT,
            self::EMAIL_PROVIDER_ERROR,
            self::SECURITY_SETTINGS_UPDATED,
            self::TRANSACTION_DEPOSIT_INITIATED,
            self::TRANSACTION_WITHDRAWAL_INITIATED,
            self::TRANSACTION_WITHDRAWAL_FAILED_INSUFFICIENT_FUNDS,
            self::WITHDRAWAL_REQUEST_CREATED,
            self::WITHDRAWAL_REQUEST_APPROVED_MANUAL,
            self::WITHDRAWAL_REQUEST_REJECTED,
            self::WITHDRAWAL_REQUEST_PROCESSING_STARTED,
            self::WITHDRAWAL_REQUEST_PROCESSING_SKIPPED,
            self::WITHDRAWAL_REQUEST_CONFIRMED,
            self::WITHDRAWAL_REQUEST_FAILED,
            self::WITHDRAWAL_REQUEST_REFUND_ISSUED,
            self::WITHDRAWAL_REQUEST_WEBHOOK_CONFIRMED,
            self::WITHDRAWAL_REQUEST_WEBHOOK_FAILED,
            self::LEDGER_ENTRY_CREATED,
            self::GAME_LAUNCH_INITIATED,
            self::GAME_LAUNCH_SUCCESS,
            self::GAME_LAUNCH_FAILED,
            self::GAME_LAUNCH_PROVIDER_FAILURE,
            self::GAME_LAUNCH_RUNTIME_FAILURE,
            self::SLOTEGRATOR_WEBHOOK_FAILED,
            self::SLOTEGRATOR_BET_PROCESSED,
            self::SLOTEGRATOR_BET_FAILED,
            self::SLOTEGRATOR_WIN_PROCESSED,
            self::SLOTEGRATOR_WIN_FAILED,
            self::SLOTEGRATOR_REFUND_PROCESSED,
            self::SLOTEGRATOR_REFUND_FAILED,
            self::SLOTEGRATOR_ROLLBACK_PROCESSED,
            self::SLOTEGRATOR_ROLLBACK_FAILED,
            self::CPAY_ACCOUNT_WALLETS_REFRESHED,
            self::FRONTEND_TRACKING_BOOTSTRAPPED,
        ];
    }

    public static function fromEmailProviderEvent(string $eventType): string
    {
        return match ($eventType) {
            'mailer_resolve_fallback' => self::EMAIL_MAILER_RESOLVE_FALLBACK,
            'mailer_resolve_resend' => self::EMAIL_MAILER_RESOLVE_RESEND,
            'admin_registration_otp_sent' => self::EMAIL_ADMIN_REGISTRATION_OTP_SENT,
            'player_registration_otp_sent' => self::EMAIL_PLAYER_REGISTRATION_OTP_SENT,
            'player_password_reset_otp_sent' => self::EMAIL_PLAYER_PASSWORD_RESET_OTP_SENT,
            default => self::EMAIL_PROVIDER_ERROR,
        };
    }

    public static function slotegratorProcessed(string $action): string
    {
        return match ($action) {
            'bet' => self::SLOTEGRATOR_BET_PROCESSED,
            'win' => self::SLOTEGRATOR_WIN_PROCESSED,
            'refund' => self::SLOTEGRATOR_REFUND_PROCESSED,
            'rollback' => self::SLOTEGRATOR_ROLLBACK_PROCESSED,
            default => self::SLOTEGRATOR_WEBHOOK_FAILED,
        };
    }

    public static function slotegratorFailed(string $action): string
    {
        return match ($action) {
            'bet' => self::SLOTEGRATOR_BET_FAILED,
            'win' => self::SLOTEGRATOR_WIN_FAILED,
            'refund' => self::SLOTEGRATOR_REFUND_FAILED,
            'rollback' => self::SLOTEGRATOR_ROLLBACK_FAILED,
            default => self::SLOTEGRATOR_WEBHOOK_FAILED,
        };
    }
}
