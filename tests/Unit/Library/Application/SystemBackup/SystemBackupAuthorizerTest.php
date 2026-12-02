<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\SystemBackup;

use App\Security\Application\Action;
use App\Security\Domain\Model\User\User;
use App\Tests\Unit\Library\Domain\Model\SystemBackup\SystemBackupMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;

class SystemBackupAuthorizerTest extends TestCase
{
    public function testSuperAdminCanListAndView(): void
    {
        $sut = SystemBackupAuthorizerMother::create();
        $systemBackup = SystemBackupMother::running();

        $this->assertTrue($sut->canDoThat($systemBackup, Action::List, UserMother::superAdminUser()));
        $this->assertTrue($sut->canDoThat($systemBackup, Action::View, UserMother::superAdminUser()));
    }

    /**
     * @return array<string, array{0: User}>
     */
    public static function nonSuperAdminUsers(): array
    {
        return [
            'admin' => [UserMother::adminUser()],
            'owner' => [UserMother::ownerUser()],
            'user' => [UserMother::registeredUser()],
        ];
    }

    /**
     * @dataProvider nonSuperAdminUsers
     */
    public function testNonSuperAdminCannotListNorView(User $user): void
    {
        $sut = SystemBackupAuthorizerMother::create();
        $systemBackup = SystemBackupMother::running();

        $this->assertFalse($sut->canDoThat($systemBackup, Action::List, $user));
        $this->assertFalse($sut->canDoThat($systemBackup, Action::View, $user));
    }

    /**
     * @return array<string, array{0: User}>
     */
    public static function allUsers(): array
    {
        return [
            'super admin' => [UserMother::superAdminUser()],
            'admin' => [UserMother::adminUser()],
            'owner' => [UserMother::ownerUser()],
            'user' => [UserMother::registeredUser()],
        ];
    }

    /**
     * @dataProvider allUsers
     */
    public function testNobodyCanRegisterEditNorRemove(User $user): void
    {
        $sut = SystemBackupAuthorizerMother::create();
        $systemBackup = SystemBackupMother::running();

        $this->assertFalse($sut->canDoThat($systemBackup, Action::Register, $user));
        $this->assertFalse($sut->canDoThat($systemBackup, Action::Edit, $user));
        $this->assertFalse($sut->canDoThat($systemBackup, Action::Remove, $user));
    }

    public function testSupportsOnlySystemBackups(): void
    {
        $sut = SystemBackupAuthorizerMother::create();

        $this->assertTrue($sut->supports(SystemBackupMother::running()));
        $this->assertFalse($sut->supports(new \stdClass()));
    }
}
