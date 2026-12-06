<?php

declare(strict_types=1);

namespace App\Command;

use App\Api\GatewayException;
use App\Repository\ChargeRepository;
use App\Webhooks\ChargeCancellation;
use App\Webhooks\ChargeSettlement;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Simulates the bank confirming (or rejecting) a pending Pix/boleto charge,
 * like the dashboard buttons that arrive in M3.
 */
#[AsCommand(name: 'gateway:charge:settle', description: 'Simulate bank outcome for a charge: paid, failed or refund-complete')]
class SettleChargeCommand extends Command
{
    public function __construct(
        private ChargeRepository $charges,
        private ChargeSettlement $settlement,
        private ChargeCancellation $cancellation,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('charge-id', InputArgument::REQUIRED, 'Charge id (ch_...)')
            ->addOption('outcome', null, InputOption::VALUE_REQUIRED, 'paid, failed or refund-complete', ChargeSettlement::OUTCOME_PAID)
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $style = new SymfonyStyle($input, $output);

        $outcome = (string) $input->getOption('outcome');
        if (!in_array($outcome, [
            ChargeSettlement::OUTCOME_PAID,
            ChargeSettlement::OUTCOME_FAILED,
            'refund-complete',
        ], true)) {
            $style->error('outcome must be "paid", "failed" or "refund-complete"');

            return Command::FAILURE;
        }

        $chargeId = (string) $input->getArgument('charge-id');
        $charge = $this->charges->find($chargeId);
        if ($charge === null) {
            throw new GatewayException(\sprintf('charge not found: %s', $chargeId), 404);
        }

        $result = match ($outcome) {
            ChargeSettlement::OUTCOME_PAID => $this->settlement->settle($charge, ChargeSettlement::OUTCOME_PAID, 'Paid via simulate command'),
            ChargeSettlement::OUTCOME_FAILED => $this->settlement->settle($charge, ChargeSettlement::OUTCOME_FAILED, 'Rejected via simulate command'),
            'refund-complete' => $this->cancellation->completeRefund($charge),
        };

        if ($result['charge'] === null) {
            $style->warning(\sprintf('charge %s is already terminal (%s); nothing to do', $chargeId, $charge->getStatus()));

            return Command::SUCCESS;
        }

        $style->success(\sprintf(
            'charge %s -> %s | order %s -> %s (webhooks queued if endpoints configured)',
            $chargeId,
            $result['charge'],
            $charge->getOrder()->getId(),
            $result['order'],
        ));

        return Command::SUCCESS;
    }
}
