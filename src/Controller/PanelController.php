<?php

namespace App\Controller;

use App\Form\PanelRecordType;
use App\Panel\PanelRecords;
use App\Panel\Section;
use App\Security\Account;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Component\Security\Http\Attribute\{CurrentUser, IsGranted};

#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class PanelController extends AbstractController
{
    #[AdminRoute('/{section<users|stations|forecasts>}', name: 'list', options: ['methods' => ['GET']])]
    public function listing(Section $section, PanelRecords $records, #[MapQueryParameter] string $q = '', #[MapQueryParameter] int $page = 1, #[MapQueryParameter] string $status = ''): Response
    {
        $this->authorize($section);

        return $this->render('panel/list.html.twig', $records->listing($section, $q, $page, $status) + compact('section', 'q', 'status'));
    }

    #[AdminRoute('/{section<users|stations|forecasts>}/new', name: 'new', options: ['methods' => ['GET', 'POST']])]
    #[AdminRoute('/{section<users|stations|forecasts>}/{id<\d+>}/edit', name: 'edit', options: ['methods' => ['GET', 'POST']])]
    public function edit(Section $section, Request $request, PanelRecords $records, #[CurrentUser] Account $actor, ?int $id = null): Response
    {
        $this->authorize($section);
        $data = null === $id ? [] : $records->get($section, $id);
        if (Section::Forecasts === $section) {
            $data['forecast_at'] = new \DateTimeImmutable($data['forecast_at'] ?? 'now');
        } else {
            $data['active'] = (bool) ($data['active'] ?? true);
        }
        $form = $this->createForm(PanelRecordType::class, $data, ['section' => $section, 'editing' => null !== $id]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $records->save($section, $id, array_intersect_key($form->getData(), $form->all()), $actor);
                $this->addFlash('notice', 'Zapisano zmiany.');

                return $this->redirectToRoute('panel_list', ['section' => $section->value], 303);
            } catch (UniqueConstraintViolationException) {
                $form->addError(new FormError('Taki wpis już istnieje.'));
            } catch (\DomainException $error) {
                $form->addError(new FormError($error->getMessage()));
            }
        }

        return $this->render('panel/edit.html.twig', compact('section', 'form', 'id'));
    }

    #[AdminRoute('/{section<users|stations|forecasts>}/{id<\d+>}/delete', name: 'delete', options: ['methods' => ['POST']])]
    public function delete(Section $section, int $id, Request $request, PanelRecords $records, #[CurrentUser] Account $actor): Response
    {
        $this->authorize($section);
        $this->verifyToken($request, 'delete-'.$section->value.'-'.$id);
        try {
            $records->delete($section, $id, $actor);
            $this->addFlash('notice', 'Usunięto wpis.');
        } catch (\DomainException $error) {
            $this->addFlash('notice', $error->getMessage());
        }

        return $this->redirectToRoute('panel_list', ['section' => $section->value], 303);
    }

    #[AdminRoute('/forecasts/{id<\d+>}', name: 'preview', options: ['methods' => ['GET']])]
    #[IsGranted('ROLE_METEOROLOGIST')]
    public function preview(int $id, PanelRecords $records): Response
    {
        return $this->render('panel/preview.html.twig', ['section' => Section::Forecasts, 'row' => $records->get(Section::Forecasts, $id)]);
    }

    #[AdminRoute('/forecasts/{id<\d+>}/approve', name: 'approve', options: ['methods' => ['POST']])]
    #[IsGranted('ROLE_METEOROLOGIST')]
    public function approve(int $id, Request $request, PanelRecords $records): Response
    {
        $this->verifyToken($request, 'approve-'.$id);
        $records->approve($id);
        $this->addFlash('notice', 'Zatwierdzono prognozę.');

        return $this->redirectToRoute('panel_list', ['section' => 'forecasts'], 303);
    }

    private function authorize(Section $section): void
    {
        $this->denyAccessUnlessGranted(Section::Users === $section ? 'ROLE_ADMIN' : 'ROLE_METEOROLOGIST');
    }

    private function verifyToken(Request $request, string $key): void
    {
        if (!$this->isCsrfTokenValid($key, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Formularz wygasł.');
        }
    }
}
