<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Security;

use Contao\BackendUser;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Kikmedia\ContaoH5pBundle\Repository\H5pRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, CreateAction|ReadAction|UpdateAction|DeleteAction>
 */
final class H5pDataContainerVoter extends Voter
{
    private const CONTENT = ContaoCorePermissions::DC_PREFIX.'tl_h5p_content';

    private const LIBRARY = ContaoCorePermissions::DC_PREFIX.'tl_h5p_library';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly H5pRepository $repository,
    ) {
    }

    public function supportsAttribute(string $attribute): bool
    {
        return \in_array($attribute, [self::CONTENT, self::LIBRARY], true);
    }

    public function supportsType(string $subjectType): bool
    {
        return \in_array($subjectType, [CreateAction::class, ReadAction::class, UpdateAction::class, DeleteAction::class], true);
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $this->supportsAttribute($attribute)
            && ($subject instanceof CreateAction || $subject instanceof ReadAction || $subject instanceof UpdateAction || $subject instanceof DeleteAction);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, mixed $vote = null): bool
    {
        $user = $token->getUser();

        if (!$user instanceof BackendUser) {
            return false;
        }

        if (self::LIBRARY === $attribute) {
            if (!$this->accessDecisionManager->decide($token, ['ROLE_ADMIN'])) {
                return false;
            }

            if ($subject instanceof DeleteAction) {
                $id = (int) $subject->getCurrentId();

                return 0 === $this->repository->countLibraryUsageByContent($id)
                    && 0 === $this->repository->countLibraryUsageByLibraries($id)
                    && 0 === $this->repository->countContent($id);
            }

            return $subject instanceof ReadAction || $subject instanceof CreateAction;
        }

        if (!$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_ACCESS_MODULE], 'h5p')) {
            return false;
        }

        if ($subject instanceof DeleteAction) {
            return 0 === $this->repository->countElementsUsingContent((int) $subject->getCurrentId());
        }

        return true;
    }
}
