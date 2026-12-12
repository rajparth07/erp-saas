<?php

namespace App\Domain\Notifications\Support;

use InvalidArgumentException;

/**
 * What the in-app copy of a business notification shows: a short title, an optional body and an
 * optional link to a page of the same business. Write it for the person receiving it: send each
 * notification only to people whose permissions allow them to see what it describes, and keep
 * customer, financial and payment details out of notifications for manufacturers and warehouse
 * staff unless their permissions cover them.
 */
final readonly class NotificationMessage
{
    public const int MAX_TITLE = 150;

    public const int MAX_BODY = 500;

    public function __construct(
        public string $title,
        public ?string $body = null,
        public ?string $path = null,
    ) {
        if (trim($title) === '' || mb_strlen($title) > self::MAX_TITLE) {
            throw new InvalidArgumentException('A notification title is 1 to '.self::MAX_TITLE.' characters.');
        }

        if ($body !== null && mb_strlen($body) > self::MAX_BODY) {
            throw new InvalidArgumentException('A notification body is at most '.self::MAX_BODY.' characters.');
        }

        if ($path !== null && ! NotificationLinks::isPortalPath($path)) {
            throw new InvalidArgumentException('A notification links only to a portal page of the business, as a path such as /app/{business}/orders/12.');
        }
    }

    /**
     * @return array{title: string, body: string|null, path: string|null}
     */
    public function toArray(): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'path' => $this->path];
    }
}
