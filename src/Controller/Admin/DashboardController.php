<?php

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\{Dashboard, MenuItem, UserMenu};
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[AdminDashboard(routePath: '/panel', routeName: 'panel', routeOptions: ['defaults' => ['_locale' => 'pl']])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class DashboardController extends AbstractDashboardController
{
    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig');
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()->setTitle('Pogodynka');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Pulpit');
        if ($this->isGranted('ROLE_ADMIN')) {
            yield MenuItem::linkToRoute('Użytkownicy', null, 'panel_list', ['section' => 'users']);
        }
        if ($this->isGranted('ROLE_METEOROLOGIST')) {
            yield MenuItem::linkToRoute('Stacje', null, 'panel_list', ['section' => 'stations']);
            yield MenuItem::linkToRoute('Prognozy', null, 'panel_list', ['section' => 'forecasts']);
        }
        yield MenuItem::linkToRoute('Strona główna', null, 'weather_home');
    }

    public function configureUserMenu(UserInterface $user): UserMenu
    {
        return UserMenu::new()->setName($user->getUserIdentifier())->displayUserName();
    }
}
