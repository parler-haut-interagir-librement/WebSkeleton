<?php

declare(strict_types=1);

namespace App\Account\Infrastructure\Http\Admin;

use App\Account\Domain\AccountId;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Turns the account identifier of an administration URL into an AccountId before EasyAdmin looks the account up.
 *
 * Since 5.11, EasyAdmin converts the identifier of its URL with the DBAL type of the column before calling find(), and
 * answers 404 when the type refuses it; AccountIdType refuses every string, so the string of a real account would be
 * refused too. Any other string is left as it is: AccountIdType refuses it and EasyAdmin answers 404.
 *
 * Priority 2: after the router (32) has set the attributes, before EasyAdmin builds its context (1).
 *
 * @see AdminAccountIdTest
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 2)]
final readonly class AdminAccountId
{
    public function __invoke(RequestEvent $event): void
    {
        $attributes = $event->getRequest()->attributes;
        $id = $attributes->get(EA::ENTITY_ID);

        if (UserCrudController::class !== $attributes->get(EA::CRUD_CONTROLLER_FQCN) || !\is_string($id)) {
            return;
        }

        try {
            $attributes->set(EA::ENTITY_ID, AccountId::fromString($id));
        } catch (InvalidValue) {
        }
    }
}
