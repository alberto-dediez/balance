<?php

declare(strict_types=1);

namespace App\Tests\Unit\DataExchange\Application\Exportation;

use App\DataExchange\Domain\Model\Exportation\ExportationType;
use App\DataExchange\Domain\Model\Exportation\ExportColumnDefinition;
use App\Security\Domain\Model\User\User;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Translation\TranslatableMessage;

class FakeExportationType implements ExportationType
{
    private ?object $receivedFilter = null;

    /**
     * @param array<int, array<string, scalar|null>> $rows
     * @param (\Closure(User, ?object): bool)|null   $authorization
     */
    public function __construct(
        private readonly bool $authorized = true,
        private readonly array $rows = [
            ['username' => 'alice', 'roles' => 'Admin'],
            ['username' => 'bob', 'roles' => 'User'],
        ],
        private readonly string $code = 'users',
        private readonly ?\Closure $authorization = null,
    ) {}

    public function code(): string
    {
        return $this->code;
    }

    public function name(): string|TranslatableMessage
    {
        return 'Users';
    }

    public function returnRoute(): string
    {
        return 'admin_users';
    }

    public function columnDefinitions(): array
    {
        return [
            new ExportColumnDefinition('username', new TranslatableMessage('Username')),
            new ExportColumnDefinition('roles', new TranslatableMessage('Roles')),
        ];
    }

    public function filterFormClass(): string
    {
        return TextType::class;
    }

    public function createFilter(): object
    {
        return new \stdClass();
    }

    public function dehydrateFilter(object $filter): array
    {
        return [];
    }

    public function hydrateFilter(array $criteria): object
    {
        return new \stdClass();
    }

    public function rows(object $filter, array $selectedColumnKeys): iterable
    {
        yield from $this->rows;
    }

    public function isAuthorized(User $user, ?object $filter = null): bool
    {
        $this->receivedFilter = $filter;

        if ($this->authorization instanceof \Closure) {
            return ($this->authorization)($user, $filter);
        }

        return $this->authorized;
    }

    public function receivedFilter(): ?object
    {
        return $this->receivedFilter;
    }
}
