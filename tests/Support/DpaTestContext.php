<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Tests\Support;

use OCA\FlzDpa\Service\DpaRoleResolver;
use OCA\FlzDpa\Service\InstanceTimezone;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use OCP\AppFramework\Utility\ITimeFactory;
use DateTimeImmutable;

final class DpaTestContext
{
    public IUser $user;
    public IUserSession $session;
    public IGroupManager $groups;
    public ITimeFactory $clock;
    public array $configuration = [
        'dpa' => 'dpa-members',
        'br' => 'br-members',
        'gf' => 'gf-members',
        'dpo' => 'privacy-members',
        'eb' => 'eb-members',
    ];

    public function __construct()
    {
        $this->clock = new class ((new DateTimeImmutable('2026-12-04T09:00:00Z'))->getTimestamp()) implements ITimeFactory
        {
            public function __construct(public int $timestamp)
            {
            }

            public function getTime(): int
            {
                return $this->timestamp;
            }
        };
        $this->user = new class implements IUser
        {
            public string $uid = 'br-user';
            public bool $enabled = true;

            public function getUID()
            {
                return $this->uid;
            }

            public function getDisplayName()
            {
                return $this->uid;
            }

            public function isEnabled()
            {
                return $this->enabled;
            }
        };
        $this->session = new class ($this->user) implements IUserSession
        {
            public function __construct(public ?IUser $user)
            {
            }

            public function getUser()
            {
                return $this->user;
            }
        };
        $this->groups = new class implements IGroupManager
        {
            public array $existing = ['dpa-members', 'br-members', 'gf-members', 'privacy-members', 'eb-members', 'admin'];
            public array $memberships = [
                'br-user' => ['dpa-members', 'br-members'],
                'gf-user' => ['dpa-members', 'gf-members'],
                'other-user' => ['dpa-members'],
                'privacy-user' => ['privacy-members'],
                'admin-user' => ['admin'],
                'outsider' => ['br-members'],
                'ambiguous-user' => ['dpa-members', 'br-members', 'gf-members'],
                'eb-user' => ['eb-members'],
                'eb-demo' => ['eb-members'],
                'eb-foreign' => [],
            ];

            public function groupExists($gid)
            {
                return in_array($gid, $this->existing, true);
            }

            public function isInGroup($userId, $group)
            {
                return in_array($group, $this->memberships[$userId] ?? [], true);
            }

            public function isAdmin(string $userId): bool
            {
                return $this->isInGroup($userId, 'admin');
            }

            public function getUserGroupIds(IUser $user): array
            {
                return $this->memberships[$user->getUID()] ?? [];
            }
        };
    }

    public function resolver(): DpaRoleResolver
    {
        return new DpaRoleResolver($this->session, $this->groups, $this->configuration);
    }

    public function timezone(): InstanceTimezone
    {
        return new InstanceTimezone(new class implements IConfig
        {
            public function getSystemValueString(string $key, string $default = ''): string
            {
                return $key === 'timezone' ? 'Europe/Berlin' : $default;
            }
        });
    }
}
