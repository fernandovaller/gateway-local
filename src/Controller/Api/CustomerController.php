<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\GatewayException;
use App\Api\IdGenerator;
use App\Api\JsonBody;
use App\Api\Paginator;
use App\Api\PayloadBuilder;
use App\Entity\Customer;
use App\Repository\CustomerRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
class CustomerController
{
    public function __construct(
        private CustomerRepository $customers,
        private EntityManagerInterface $em,
    ) {
    }

    #[Route('/core/v5/customers', name: 'api_customers_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $body = JsonBody::parse($request);

        if (!isset($body['name']) || !is_string($body['name']) || trim($body['name']) === '') {
            throw new GatewayException('name is required', 400);
        }
        $name = trim($body['name']);
        if (mb_strlen($name) > 64) {
            throw new GatewayException('name must be at most 64 chars', 400);
        }

        // Idempotent upsert by store-side code.
        if (isset($body['code']) && is_string($body['code']) && $body['code'] !== '') {
            $existing = $this->customers->findOneBy(['code' => $body['code']]);
            if ($existing !== null) {
                return new JsonResponse(PayloadBuilder::customer($existing), 200);
            }
        }

        $customer = new Customer(IdGenerator::customerId());
        $customer->setName($name);

        if (isset($body['email'])) {
            $email = (string) $body['email'];
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new GatewayException('email is invalid', 400);
            }
            $customer->setEmail($email);
        }

        if (isset($body['type'])) {
            if (!in_array($body['type'], Customer::STATUS_TYPES, true)) {
                throw new GatewayException('type must be individual or company', 400);
            }
            $customer->setType($body['type']);
        }

        if (isset($body['code']) && is_string($body['code'])) {
            if (mb_strlen($body['code']) > 52) {
                throw new GatewayException('code must be at most 52 chars', 400);
            }
            $customer->setCode($body['code']);
        }

        foreach (['document', 'document_type'] as $field) {
            if (isset($body[$field]) && is_scalar($body[$field])) {
                $setter = 'set'.str_replace('_', '', ucwords($field, '_'));
                $customer->$setter((string) $body[$field]);
            }
        }

        if (is_array($body['address'] ?? null)) {
            $customer->setAddress($body['address']);
        }
        if (is_array($body['phones'] ?? null)) {
            $customer->setPhones($body['phones']);
        }
        if (is_array($body['metadata'] ?? null)) {
            $customer->setMetadata($body['metadata']);
        }

        $this->em->persist($customer);
        $this->em->flush();

        return new JsonResponse(PayloadBuilder::customer($customer), 200);
    }

    #[Route('/core/v5/customers', name: 'api_customers_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $qb = $this->customers->createQueryBuilder('c')
            ->orderBy('c.createdAt', 'DESC');

        $payload = self::paginate($qb, $request, static fn (Customer $c) => PayloadBuilder::customer($c));

        return new JsonResponse($payload);
    }

    #[Route('/core/v5/customers/{customerId}', name: 'api_customers_get', methods: ['GET'])]
    public function get(string $customerId): JsonResponse
    {
        $customer = $this->customers->find($customerId);
        if ($customer === null) {
            throw new GatewayException(\sprintf('customer not found: %s', $customerId), 404);
        }

        return new JsonResponse(PayloadBuilder::customer($customer));
    }

    #[Route('/core/v5/customers/{customerId}', name: 'api_customers_update', methods: ['PUT'])]
    public function update(string $customerId, Request $request): JsonResponse
    {
        $customer = $this->customers->find($customerId);
        if ($customer === null) {
            throw new GatewayException(\sprintf('customer not found: %s', $customerId), 404);
        }

        $body = JsonBody::parse($request);

        if (isset($body['name']) && is_string($body['name']) && trim($body['name']) !== '') {
            $customer->setName(trim($body['name']));
        }
        if (isset($body['email']) && is_string($body['email'])) {
            if ($body['email'] !== '' && !filter_var($body['email'], FILTER_VALIDATE_EMAIL)) {
                throw new GatewayException('email is invalid', 400);
            }
            $customer->setEmail($body['email']);
        }
        if (isset($body['type']) && in_array($body['type'], Customer::STATUS_TYPES, true)) {
            $customer->setType($body['type']);
        }
        if (is_array($body['address'] ?? null)) {
            $customer->setAddress($body['address']);
        }
        if (is_array($body['phones'] ?? null)) {
            $customer->setPhones($body['phones']);
        }
        if (is_array($body['metadata'] ?? null)) {
            $customer->setMetadata($body['metadata']);
        }

        $this->em->flush();

        return new JsonResponse(PayloadBuilder::customer($customer));
    }

    #[Route('/core/v5/customers/{customerId}', name: 'api_customers_delete', methods: ['DELETE'])]
    public function delete(string $customerId): JsonResponse
    {
        $customer = $this->customers->find($customerId);
        if ($customer === null) {
            throw new GatewayException(\sprintf('customer not found: %s', $customerId), 404);
        }

        $this->em->remove($customer);
        $this->em->flush();

        return new JsonResponse(null, 204);
    }

    /**
     * @param callable(Customer): array $render
     */
    public static function paginate(\Doctrine\ORM\QueryBuilder $qb, Request $request, callable $render): array
    {
        return Paginator::paginate($qb, $request, 'c.id', $render);
    }
}
