<?php

declare(strict_types=1);

namespace App\Tests\Unit\Account\Infrastructure\Http\Admin;

use App\Account\Domain\AccountId;
use App\Account\Infrastructure\Http\Admin\AdminAccountId;
use App\Account\Infrastructure\Http\Admin\UserCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

#[CoversClass(AdminAccountId::class)]
final class AdminAccountIdTest extends TestCase
{
    public function testTheStringOfAnAccountIdBecomesTheAccountId(): void
    {
        $id = AccountId::generate();
        $request = $this->request(UserCrudController::class, $id->toString());

        $this->listen($request);

        $converted = $request->attributes->get(EA::ENTITY_ID);
        self::assertInstanceOf(AccountId::class, $converted);
        self::assertTrue($converted->equals($id));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function strangers(): iterable
    {
        yield 'not a UUID' => ['not-a-uuid'];
        yield 'a UUIDv4' => ['0196b6a0-0000-4000-8000-000000000000'];
        yield 'empty' => [''];
    }

    #[DataProvider('strangers')]
    public function testAnyOtherStringIsLeftForEasyAdminToRefuse(string $id): void
    {
        $request = $this->request(UserCrudController::class, $id);

        $this->listen($request);

        self::assertSame($id, $request->attributes->get(EA::ENTITY_ID));
    }

    public function testTheIdentifierOfAnotherCrudControllerIsLeftAlone(): void
    {
        $id = AccountId::generate()->toString();
        $request = $this->request('App\Other\OtherCrudController', $id);

        $this->listen($request);

        self::assertSame($id, $request->attributes->get(EA::ENTITY_ID));
    }

    public function testARequestWithoutIdentifierGetsNone(): void
    {
        $request = $this->request(UserCrudController::class, null);

        $this->listen($request);

        self::assertFalse($request->attributes->has(EA::ENTITY_ID));
    }

    public function testAnIdentifierAlreadyBuiltIsKept(): void
    {
        $id = AccountId::generate();
        $request = $this->request(UserCrudController::class, $id);

        $this->listen($request);

        self::assertSame($id, $request->attributes->get(EA::ENTITY_ID));
    }

    private function request(string $controller, string|AccountId|null $id): Request
    {
        $request = new Request();
        $request->attributes->set(EA::CRUD_CONTROLLER_FQCN, $controller);

        if (null !== $id) {
            $request->attributes->set(EA::ENTITY_ID, $id);
        }

        return $request;
    }

    private function listen(Request $request): void
    {
        new AdminAccountId()(new RequestEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST));
    }
}
