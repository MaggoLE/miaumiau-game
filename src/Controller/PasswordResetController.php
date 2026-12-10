<?php

namespace App\Controller;

use App\Account\AccountMailer;
use App\Form\EmailRequestType;
use App\Form\NewPasswordType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class PasswordResetController extends AbstractController
{
    #[Route('/passwort-vergessen', name: 'app_forgot_password', methods: ['GET', 'POST'])]
    public function request(
        Request $request,
        UserRepository $users,
        AccountMailer $mailer,
        #[Autowire(service: 'limiter.password_reset')]
        RateLimiterFactoryInterface $passwordResetLimiter,
    ): Response {
        $form = $this->createForm(EmailRequestType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $email = mb_strtolower(trim($form->get('email')->getData()));
            $user = $users->findOneByEmail($email);
            if (null !== $user && $passwordResetLimiter->create($email)->consume()->isAccepted()) {
                $mailer->sendPasswordReset($user);
            }

            // The same answer in every case, so that nobody learns which addresses are registered.
            return $this->redirectToRoute('app_forgot_password_sent', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('account/forgot_password.html.twig', ['form' => $form]);
    }

    #[Route('/passwort-vergessen/mail-verschickt', name: 'app_forgot_password_sent', methods: ['GET'])]
    public function sent(): Response
    {
        return $this->render('account/forgot_password_sent.html.twig');
    }

    #[Route('/passwort-neu', name: 'app_reset_password', methods: ['GET', 'POST'])]
    public function reset(Request $request, UriSigner $uriSigner, UserRepository $users, UserPasswordHasherInterface $hasher, EntityManagerInterface $entityManager): Response
    {
        $user = $uriSigner->checkRequest($request) ? $users->find($request->query->getString('id')) : null;
        if (null === $user || !hash_equals(AccountMailer::passwordCheck($user), $request->query->getString('check'))) {
            return $this->render('account/reset_failed.html.twig', response: new Response(status: Response::HTTP_BAD_REQUEST));
        }

        // The form posts to the signed link, so the link is checked again.
        $form = $this->createForm(NewPasswordType::class, options: ['action' => $request->getRequestUri()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($hasher->hashPassword($user, $form->get('plainPassword')->getData()));
            // The link came by mail, so the address works.
            $user->markVerified();
            $entityManager->flush();
            $this->addFlash('success', 'Dein neues Passwort ist gespeichert. Du kannst dich jetzt anmelden.');

            return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('account/reset_password.html.twig', ['form' => $form]);
    }
}
