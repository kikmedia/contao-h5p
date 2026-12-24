<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\Security;

use Contao\BackendUser;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Kikmedia\ContaoH5pBundle\Security\H5pEditorVoter;
use Kikmedia\ContaoH5pBundle\Security\H5pPermissions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class H5pEditorVoterTest extends TestCase
{
    public function testGrantsWithModuleAndEditPermission(): void
    {
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(module: true, edit: true));
    }

    public function testDeniesWithoutEditPermission(): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(module: true, edit: false));
    }

    public function testDeniesWithoutModuleAccess(): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(module: false, edit: true));
    }

    public function testDeniesNonBackendUser(): void
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn(null);

        $voter = new H5pEditorVoter($this->createStub(AccessDecisionManagerInterface::class));

        $this->assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, null, [H5pPermissions::EDIT_CONTENT]));
    }

    public function testAbstainsOnOtherAttributes(): void
    {
        $voter = new H5pEditorVoter($this->createStub(AccessDecisionManagerInterface::class));

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($this->createStub(TokenInterface::class), null, ['ROLE_ADMIN']));
    }

    public function testRejectsInvalidSubject(): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(module: true, edit: true, subject: -3));
    }

    private function vote(bool $module, bool $edit, mixed $subject = 5): int
    {
        $user = $this->createStub(BackendUser::class);
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        $decisions = $this->createStub(AccessDecisionManagerInterface::class);
        $decisions->method('decide')->willReturnCallback(static function (TokenInterface $t, array $attributes, mixed $object = null) use ($module, $edit): bool {
            return match ($attributes[0]) {
                ContaoCorePermissions::USER_CAN_ACCESS_MODULE => 'h5p' === $object && $module,
                H5pPermissions::USER_FIELD => 'edit' === $object && $edit,
                default => false,
            };
        });

        return (new H5pEditorVoter($decisions))->vote($token, $subject, [H5pPermissions::EDIT_CONTENT]);
    }
}
