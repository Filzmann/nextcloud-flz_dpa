<?php

declare(strict_types=1);

namespace OCP\Notification;

use DateTimeImmutable;

interface INotification
{
    public function setApp(string $app): self;
    public function getApp(): string;
    public function setUser(string $user): self;
    public function getUser(): string;
    public function setDateTime(DateTimeImmutable $dateTime): self;
    public function setObject(string $type, string $id): self;
    public function getObjectType(): string;
    public function getObjectId(): string;
    public function setSubject(string $subject, array $parameters = []): self;
    public function getSubject(): string;
    public function setMessage(string $message, array $parameters = []): self;
    public function getMessage(): string;
}
