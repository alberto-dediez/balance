<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Api\Account;

use App\Security\Application\Account\Register\RegisterAccountRequest;
use App\Security\Application\Account\Register\RegisterAccountService;
use App\Security\Domain\Model\Account\AccountType;
use App\Security\Domain\Model\Account\MultipleAccountTypesException;
use App\Security\Domain\Model\User\Role;
use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use Nelmio\ApiDocBundle\Attribute\Areas;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/accounts', name: 'api_accounts_register', methods: ['POST'])]
#[Areas(['admin'])]
#[OA\Post(description: '[Only for admins] Register a new account', summary: 'Register a new account', tags: ['Security'])]
#[OA\Response(
    response: 200,
    description: 'Returns info about new registered account',
    content: new Model(type: AccountResponse::class),
)]
class RegisterController extends AbstractController
{
    public function __invoke(
        #[MapRequestPayload()]
        RegisterAccountApiRequest $request,
        RegisterAccountService $register,
        LoggedUser $loggedUser,
    ): JsonResponse {
        $this->denyAccessUnlessGranted(Role::Admin->value);

        try {
            $type = AccountType::fromFlags(['consultant' => $request->consultant, 'distributor' => $request->distributor]);
        } catch (MultipleAccountTypesException $exception) {
            throw new UnprocessableEntityHttpException($exception->getMessage(), $exception);
        }

        $response = $register(
            new RegisterAccountRequest(
                name: $request->name,
                active: $request->active,
                type: $type,
            ),
            $loggedUser(),
        );

        return $this->json(new AccountResponse(
            accountId: $response->accountId->__toString(),
            name: $response->name,
            active: $response->active,
            consultant: AccountType::Consultant === $response->type,
            type: $response->type->value,
        ));
    }
}
