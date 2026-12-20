<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Controller\Backend;

use Contao\CoreBundle\Controller\Backend\AbstractBackendController;
use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Kikmedia\ContaoH5pBundle\Package\PackageImporter;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfToken;

final class UploadController extends AbstractBackendController
{
    public function __construct(
        private readonly PackageImporter $importer,
        private readonly ContaoCsrfTokenManager $csrfTokenManager,
        private readonly int $maxPackageSize,
        private readonly string $csrfTokenName,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_MODULE, 'h5p');
        $this->denyAccessUnlessGranted(ContaoCorePermissions::DC_PREFIX.'tl_h5p_content', new CreateAction('tl_h5p_content'));

        $isAdmin = $this->isGranted('ROLE_ADMIN');
        $errors = [];
        $infos = [];
        $title = '';

        if ($request->isMethod('POST')) {
            if (!$this->csrfTokenManager->isTokenValid(new CsrfToken(
                $this->csrfTokenName,
                $request->request->getString('REQUEST_TOKEN'),
            ))) {
                throw $this->createAccessDeniedException('Ungültiges Request-Token.');
            }

            $title = mb_substr(trim($request->request->getString('title')), 0, 255);
            $installLibraries = $isAdmin && $request->request->getBoolean('install_libraries');
            $librariesOnly = $isAdmin && $request->request->getBoolean('libraries_only');
            $file = $request->files->get('package');

            if (!$file instanceof UploadedFile) {
                $errors[] = 'Bitte eine .h5p-Datei auswählen.';
            } else {
                $result = $this->importer->import($file, $title, $installLibraries, $librariesOnly);
                $errors = $result->errors;
                $infos = $result->infos;

                if ($result->success) {
                    if ($librariesOnly || null === $result->contentId) {
                        return new RedirectResponse($this->generateUrl('contao_backend', ['do' => 'h5p_libraries']), Response::HTTP_SEE_OTHER);
                    }

                    return new RedirectResponse($this->generateUrl('contao_backend', [
                        'do' => 'h5p',
                        'act' => 'edit',
                        'id' => $result->contentId,
                    ]), Response::HTTP_SEE_OTHER);
                }
            }
        }

        $response = $this->render('@Contao/backend/h5p_upload.html.twig', [
            'title' => 'H5P-Paket hochladen',
            'headline' => 'H5P-Paket hochladen',
            'errors' => $errors,
            'infos' => $infos,
            'value_title' => $title,
            'is_admin' => $isAdmin,
            'max_size_mb' => intdiv($this->maxPackageSize, 1024 * 1024),
            'request_token' => $this->csrfTokenManager->getDefaultTokenValue(),
            'back_url' => $this->generateUrl('contao_backend', ['do' => 'h5p']),
        ]);

        if ([] !== $errors) {
            $response->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $response;
    }
}
