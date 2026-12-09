<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class CookieController extends AbstractController
{
    #[Route('/cookies', name: 'app_cookies', methods: ['POST'])]
    public function save(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Nieprawidłowy token CSRF.');
        }

        $choice = $request->request->getString('choice');
        $route = $request->request->getString('return_route');

        if (!in_array($route, ['app_home', 'app_privacy', 'app_login', 'app_register'], true)) {
            $route = 'app_home';
        }

        if (!in_array($choice, ['accepted', 'necessary', 'reset'], true)) {
            return new Response('Nieprawidłowy wybór.', 400);
        }

        $response = $this->redirectToRoute($route, [], 303);

        if ($choice === 'reset') {
            $response->headers->clearCookie('fitstreak_cookies');
        } else {
            $cookie = Cookie::create('fitstreak_cookies', $choice)
                ->withExpires(time() + 180 * 24 * 60 * 60)
                ->withPath('/')
                ->withSecure($request->isSecure())
                ->withHttpOnly(true)
                ->withSameSite(Cookie::SAMESITE_LAX);

            $response->headers->setCookie($cookie);
        }

        return $response;
    }
}
