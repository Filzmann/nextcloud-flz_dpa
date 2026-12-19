<?php

declare(strict_types=1);

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';
}

namespace Symfony\Component\Console\Input {
    interface InputInterface {}
}

namespace Symfony\Component\Console\Output {
    interface OutputInterface
    {
        public function writeln(string $message): void;
    }
}

namespace Symfony\Component\Console\Command {
    use Symfony\Component\Console\Input\InputInterface;
    use Symfony\Component\Console\Output\OutputInterface;

    class Command
    {
        public const SUCCESS = 0;
        public const FAILURE = 1;
        private ?string $name = null;
        private string $description = '';
        public function __construct(?string $name = null)
        {
            $this->configure();
        }
        protected function configure(): void {}
        public function setName(string $name): static { $this->name = $name; return $this; }
        public function setDescription(string $description): static { $this->description = $description; return $this; }
        public function getName(): ?string { return $this->name; }
        public function run(InputInterface $input, OutputInterface $output): int { return $this->execute($input, $output); }
        protected function execute(InputInterface $input, OutputInterface $output): int { return self::SUCCESS; }
    }
}

namespace OCA\FlzDpa\Tests {
    use OCA\FlzDpa\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;

    final class DpaCommandPack implements DemoContentPackInterface
    {
        public int $installCalls = 0;
        public int $cleanupCalls = 0;
        public function packId(): string { return 'flz_dpa-demo'; }
        public function install(): array
        {
            $this->installCalls++;
            return ['accounts' => ['createdUsers' => 2, 'reusedUsers' => 0, 'createdGroups' => 1], 'cases' => [1, 2]];
        }
        public function cleanup(): array
        {
            $this->cleanupCalls++;
            return ['deletedCases' => 2, 'deletedUsers' => 2, 'deletedGroups' => 1, 'keptGroups' => []];
        }
        public function isActive(): bool { return false; }
        public function setActive(bool $active): void {}
    }
}

namespace {
    use OCA\FlzDpa\Command\CleanupDemoCommand;
    use OCA\FlzDpa\Command\SeedDemoCommand;
    use OCA\FlzDpa\Tests\DpaCommandPack;
    use Symfony\Component\Console\Input\InputInterface;
    use Symfony\Component\Console\Output\OutputInterface;

    /* Invariante (DC-01): Die occ-Kommandos flz_dpa:demo:seed und flz_dpa:demo:cleanup
     * rufen ausschließlich das app-eigene Pack auf und liefern SUCCESS. */
    $input = new class implements InputInterface {};
    $output = new class implements OutputInterface
    {
        /** @var list<string> */
        public array $lines = [];
        public function writeln(string $message): void { $this->lines[] = $message; }
    };

    $pack = new DpaCommandPack();
    $seed = new SeedDemoCommand($pack);
    $cleanup = new CleanupDemoCommand($pack);

    if ($seed->getName() !== 'flz_dpa:demo:seed') {
        throw new RuntimeException('Seed-Kommando muss flz_dpa:demo:seed heißen, got: ' . (string)$seed->getName());
    }
    if ($cleanup->getName() !== 'flz_dpa:demo:cleanup') {
        throw new RuntimeException('Cleanup-Kommando muss flz_dpa:demo:cleanup heißen, got: ' . (string)$cleanup->getName());
    }

    if ($seed->run($input, $output) !== 0 || $pack->installCalls !== 1) {
        throw new RuntimeException('flz_dpa:demo:seed muss das Pack installieren und SUCCESS liefern.');
    }
    if (count($output->lines) < 1 || !str_contains(implode(' ', $output->lines), '2')) {
        throw new RuntimeException('flz_dpa:demo:seed muss die Anzahl der Demo-Fälle melden.');
    }
    if ($cleanup->run($input, $output) !== 0 || $pack->cleanupCalls !== 1) {
        throw new RuntimeException('flz_dpa:demo:cleanup muss das Pack aufräumen und SUCCESS liefern.');
    }

    echo "DemoCommandsTest: OK\n";
}
