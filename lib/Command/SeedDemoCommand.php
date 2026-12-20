<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Command;

use OCA\FlzDpa\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
use OCP\IL10N;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Zweck: Stellt den sicheren DPA-Demo-Pack (synthetische Demo-Fälle samt Demokonten) für automatisierte Staging-Setups bereit. */
final class SeedDemoCommand extends Command {
    public function __construct(private DemoContentPackInterface $demoPack, private ?IL10N $l10n = null) { parent::__construct(); }

    /** Lokalisierung fachlicher Texte; im Test ohne IL10N identity. */
    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }

    protected function configure(): void { $this->setName('flz_dpa:demo:seed')->setDescription($this->t('Erzeugt zwei synthetische Demo-DPA-Fälle samt Demokonten (flz-demo-dpa-*).')); }
    protected function execute(InputInterface $input, OutputInterface $output): int {
        $result = $this->demoPack->install();
        $output->writeln('<info>' . (string)count($result['cases']) . ' ' . $this->t('synthetische Demo-DPA-Fälle wurden angelegt.') . '</info>');
        return self::SUCCESS;
    }
}
