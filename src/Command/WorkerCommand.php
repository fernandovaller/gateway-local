<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Charge;
use App\Repository\TransactionRepository;
use App\Repository\WebhookDeliveryRepository;
use App\Webhooks\ChargeSettlement;
use App\Webhooks\DeliverySender;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Background worker: delivers webhook notifications (with retries) and
 * runs the Pix/boleto auto-pay timer when GATEWAY_AUTO_PAY_SECONDS > 0.
 *
 * Run for dev: symfony console gateway:worker (long-running)
 */
#[AsCommand(name: 'gateway:worker', description: 'Deliver webhooks (with retries) and apply Pix/boleto auto-pay')]
class WorkerCommand extends Command
{
    private const AUTO_PAY_BATCH = 50;

    public function __construct(
        private WebhookDeliveryRepository $deliveries,
        private DeliverySender $sender,
        private TransactionRepository $transactions,
        private ChargeSettlement $settlement,
        private EntityManagerInterface $em,
        #[Autowire('%env(int:GATEWAY_AUTO_PAY_SECONDS)%')]
        private int $autoPaySeconds,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('interval', 'i', InputOption::VALUE_REQUIRED, 'Seconds between polls when idle', 2)
            ->addOption('once', null, InputOption::VALUE_NONE, 'Run a single tick and exit (for crontab/manual tests)')
            ->addOption('timeout', 't', InputOption::VALUE_REQUIRED, 'Stop after N seconds (0 = run forever)', 0)
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $style = new SymfonyStyle($input, $output);
        $interval = max(1, (int) $input->getOption('interval'));
        $once = (bool) $input->getOption('once');
        $timeout = (int) $input->getOption('timeout');

        $style->comment(\sprintf(
            'worker started (interval=%ds auto_pay=%dd%s)',
            $interval,
            $this->autoPaySeconds,
            $once ? ' mode=once' : '',
        ));

        $startedAt = time();
        do {
            [$webhooksSent, $autoPaid] = $this->tick();

            if ($webhooksSent > 0 || $autoPaid > 0) {
                $style->writeln(\sprintf(
                    '[tick] webhooks delivered: %d | auto-paid charges: %d',
                    $webhooksSent,
                    $autoPaid,
                ));
            }

            if ($once) {
                return Command::SUCCESS;
            }

            sleep($interval);
        } while ($timeout <= 0 || time() - $startedAt < $timeout);

        $style->comment('worker stopped (timeout)');

        return Command::SUCCESS;
    }

    /**
     * @return array{0: int, 1: int} [webhook deliveries attempted, charges auto-paid]
     */
    private function tick(): array
    {
        $attempts = 0;
        foreach ($this->deliveries->findDue(20) as $delivery) {
            $this->sender->send($delivery);
            $attempts++;
        }

        $autoPaid = 0;
        if ($this->autoPaySeconds > 0) {
            foreach ($this->transactions->findPendingPixBoletoOlderThan($this->autoPaySeconds, self::AUTO_PAY_BATCH) as $transaction) {
                $charge = $transaction->getCharge();
                if ($charge === null || $charge->getStatus() !== Charge::STATUS_PENDING) {
                    continue;
                }

                $this->settlement->settle($charge, ChargeSettlement::OUTCOME_PAID, 'Auto-paid by gateway simulator');
                $autoPaid++;
            }
        }

        return [$attempts, $autoPaid];
    }
}
