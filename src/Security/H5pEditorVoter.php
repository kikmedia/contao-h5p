<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Security;

use Contao\BackendUser;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, int|null>
 */
final class H5pEditorVoter extends Voter
{
    public function __construct(private readonly AccessDecisionManagerInterface $accessDecisionManager)
    {
    }

    public function supportsAttribute(string $attribute): bool
    {
        return H5pPermissions::EDIT_CONTENT === $attribute;
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $this->supportsAttribute($attribute);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, mixed $vote = null): bool
    {
        if (!$token->getUser() instanceof BackendUser) {
            return false;
        }

        if (null !== $subject && (!\is_int($subject) || $subject < 1)) {
            return false;
        }

        return $this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_ACCESS_MODULE], 'h5p')
            && $this->accessDecisionManager->decide($token, [H5pPermissions::USER_FIELD], 'edit');
    }
}
