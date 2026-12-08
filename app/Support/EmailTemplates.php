<?php

namespace App\Support;

use App\Models\EmailTemplate;
use App\Models\Invoice;
use App\Models\Setting;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The emails that customers get. The staff can change their words; a
 * {placeholder} is filled in when the email is sent, and a paragraph with an
 * empty placeholder is left out.
 */
final class EmailTemplates
{
    /** In every email. */
    public const COMMON = ['name' => 'Customer name', 'company' => 'Your company name'];

    private const INVOICE = ['invoice_number' => 'Invoice number', 'total' => 'Total', 'balance' => 'Still to be paid', 'due_date' => 'Due date'];

    private const SERVICE = ['plan' => 'Plan name'];

    private const DOMAIN = ['domain' => 'Domain name', 'end_date' => 'End date'];

    private const WARNING = 'If this was not you, change your password and contact us now.';

    /**
     * @return array<string, array{group: string, label: string, subject: string, body: string, placeholders: array<string, string>}>
     */
    public static function all(): array
    {
        return [
            'invoice_created' => self::make('Invoices', 'New invoice', self::INVOICE,
                'Invoice {invoice_number}',
                "Hello {name},\n\nA new invoice is ready for you.\n\nPlease pay {balance} before {due_date}."),
            'invoice_reminder' => self::make('Invoices', 'Reminder before the due date', self::INVOICE,
                'Reminder: invoice {invoice_number} is due on {due_date}',
                "Hello {name},\n\nInvoice {invoice_number} for {balance} is due on {due_date}.\n\nIf you have paid it already, you can ignore this email."),
            'invoice_overdue' => self::make('Invoices', 'Invoice overdue', self::INVOICE + ['suspend_date' => 'Day the hosting on it is suspended'],
                'Invoice {invoice_number} is overdue',
                "Hello {name},\n\nInvoice {invoice_number} for {balance} was due on {due_date} and is not paid yet.\n\nPlease pay it before {suspend_date}, or the hosting on it will be suspended."),
            'payment_received' => self::make('Invoices', 'Payment received', self::INVOICE + ['amount' => 'Amount received'],
                'Payment received for invoice {invoice_number}',
                "We received {amount}. Thank you.\n\nStill to be paid: {balance}."),
            'payment_rejected' => self::make('Invoices', 'Payment not accepted', self::INVOICE + ['reason' => 'Why, from the staff'],
                'Your payment for invoice {invoice_number} was not accepted',
                "We could not confirm your payment, so the invoice is still open.\n\n{reason}"),

            'payment_refunded' => self::make('Invoices', 'Payment refunded', self::INVOICE + ['amount' => 'Amount refunded', 'where' => 'Where it went', 'reason' => 'Why, from the staff'],
                'Refund for invoice {invoice_number}',
                "Hello {name},\n\nWe refunded {amount} of invoice {invoice_number}.\n\n{where}\n\nReason: {reason}"),

            'service_ready' => self::make('Hosting', 'Hosting ready', self::SERVICE,
                'Your hosting {plan} is ready',
                'You can open the control panel from your account, without another password.'),
            'service_upgraded' => self::make('Hosting', 'Hosting upgraded', self::SERVICE,
                'Your hosting is now {plan}',
                'The new plan works now.'),
            'service_suspended' => self::make('Hosting', 'Hosting suspended', self::SERVICE + ['reason' => 'Reason'],
                'Your hosting {plan} is suspended',
                "Your websites and mailboxes do not work until it is restored. Your data is kept.\n\nReason: {reason}"),
            'service_restored' => self::make('Hosting', 'Hosting works again', self::SERVICE,
                'Your hosting {plan} works again',
                'Your websites and mailboxes work again.'),
            'service_terminated' => self::make('Hosting', 'Hosting closed', self::SERVICE + ['delete_date' => 'Day the data is deleted'],
                'Your hosting {plan} is closed',
                "Your websites and mailboxes no longer work.\n\nYour data will be deleted after {delete_date}. Contact us before that day if you want it back."),

            'service_moved' => self::make('Hosting', 'Hosting moved to another server', self::SERVICE + ['server' => 'Address of the new server'],
                'Your hosting {plan} is on a new server',
                "Your websites were copied to a new server. You open the control panel from your account, as before.\n\nIf you manage the DNS of a domain somewhere else, point it to the new server: {server}."),
            'service_given' => self::make('Hosting', 'Hosting given to another customer', self::SERVICE,
                'Your hosting {plan} was transferred',
                "It now belongs to another customer, and you will get no more invoices for it.\n\nIf you did not ask for this, contact us now."),
            'service_received' => self::make('Hosting', 'Hosting received from another customer', self::SERVICE,
                'The hosting {plan} is now yours',
                "It was transferred to your account, with the time that is already paid. The next invoice goes to you.\n\nChange the passwords of its mailboxes, databases and FTP accounts: the previous owner may know them."),

            'domain_active' => self::make('Domains', 'Domain registered', self::DOMAIN,
                '{domain} is yours',
                'It is active until {end_date}.'),
            'domain_renewed' => self::make('Domains', 'Domain renewed', self::DOMAIN,
                '{domain} is renewed',
                'It is yours until {end_date}.'),
            'domain_expired' => self::make('Domains', 'Domain expired', self::DOMAIN,
                '{domain} has expired',
                'Your website and email on it may stop working. Renew it soon, or you can lose it.'),
            'domain_transfer_started' => self::make('Domains', 'Transfer started', self::DOMAIN,
                'The transfer of {domain} has started',
                'This can take up to a week. You may get an email from your old registrar; approve the transfer there.'),
            'domain_nameservers_changed' => self::make('Domains', 'Nameservers changed', self::DOMAIN + ['nameservers' => 'New nameservers'],
                'The nameservers of {domain} have changed',
                "New nameservers: {nameservers}\n\n".self::WARNING),
            'domain_unlocked' => self::make('Domains', 'Domain unlocked', self::DOMAIN,
                '{domain} is unlocked',
                "It can now be moved to another registrar.\n\n".self::WARNING),
            'domain_code_shown' => self::make('Domains', 'Transfer code opened', self::DOMAIN,
                'The transfer code of {domain} was opened',
                "With this code the domain can be moved to another registrar.\n\n".self::WARNING),

            'login_link' => self::make('Account', 'Link to log in', ['minutes' => 'Minutes that the link works'],
                'Your link to log in to {company}',
                "Hello {name},\n\nThis link logs you in. It works once, for {minutes} minutes.\n\nIf you did not ask for it, ignore this email."),
            'ticket_answered' => self::make('Support', 'Ticket answered', ['ticket_number' => 'Ticket number', 'subject' => 'Subject of the ticket'],
                'Answer to your ticket #{ticket_number}',
                "Hello {name},\n\nWe have answered your ticket \"{subject}\".\n\nOpen it to read the answer or to reply."),
        ];
    }

    /**
     * @param  array<string, string|null>  $values  for the placeholders
     * @param  array{0: string, 1: string}  $action  button text and link
     */
    public static function mail(string $key, array $values, array $action): MailMessage
    {
        $template = self::all()[$key];
        $saved = EmailTemplate::query()->find($key);
        $values += ['company' => Setting::read('company_name', (string) config('app.name'))];

        $mail = (new MailMessage)->subject(self::fill($saved->subject ?? $template['subject'], $values, false));
        foreach (preg_split('/\R\s*\R/', trim($saved->body ?? $template['body'])) ?: [] as $paragraph) {
            if (self::hasEmpty($paragraph, $values)) {
                continue;
            }
            $mail->line(self::fill($paragraph, $values, true));
        }

        return $mail->action(...$action);
    }

    /** @return array<string, string|null> the placeholders of an invoice; the amounts only while it is open */
    public static function invoice(Invoice $invoice): array
    {
        $balance = $invoice->balance();

        return [
            'name' => $invoice->user->name,
            'invoice_number' => $invoice->number,
            'total' => Money::format($invoice->total, $invoice->currency),
            'balance' => $balance > 0 ? Money::format($balance, $invoice->currency) : null,
            'due_date' => $balance > 0 ? $invoice->due_at?->toFormattedDateString() : null,
        ];
    }

    /** @return list<string> placeholders in the text that this email does not know */
    public static function unknown(string $key, string $text): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $text, $found);

        return array_values(array_diff(array_unique($found[1]), array_keys(self::all()[$key]['placeholders'] ?? [])));
    }

    /**
     * @param  array<string, string>  $placeholders
     * @return array{group: string, label: string, subject: string, body: string, placeholders: array<string, string>}
     */
    private static function make(string $group, string $label, array $placeholders, string $subject, string $body): array
    {
        return ['group' => $group, 'label' => $label, 'subject' => $subject, 'body' => $body, 'placeholders' => self::COMMON + $placeholders];
    }

    /** @param array<string, string|null> $values */
    private static function hasEmpty(string $text, array $values): bool
    {
        preg_match_all('/\{([a-z_]+)\}/', $text, $found);

        return collect($found[1])->contains(fn (string $name) => array_key_exists($name, $values) && blank($values[$name]));
    }

    /** @param array<string, string|null> $values */
    private static function fill(string $text, array $values, bool $isMarkdown): string
    {
        return (string) preg_replace_callback('/\{([a-z_]+)\}/', function (array $match) use ($values, $isMarkdown): string {
            if (! array_key_exists($match[1], $values)) {
                return $match[0];
            }
            $value = str_replace(["\r", "\n"], ' ', (string) $values[$match[1]]);

            // What customers type must not become a link or a heading in the email.
            return $isMarkdown ? addcslashes($value, '\\`*_[]()<>#!|') : $value;
        }, $text);
    }
}
