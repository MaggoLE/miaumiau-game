<?php

namespace App\Controller;

use App\Account\AccountMailer;
use App\Entity\User;
use App\Form\EmailRequestType;
use App\Form\RegistrationType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    #[Route('/registrieren', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request, EntityManagerInterface $entityManager, UserPasswordHasherInterface $hasher, AccountMailer $mailer, ClockInterface $clock): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('home');
        }

        $user = new User($clock->now());
        $form = $this->createForm(RegistrationType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($hasher->hashPassword($user, $form->get('plainPassword')->getData()));
            $entityManager->persist($user);
            $entityManager->flush();
            $mailer->sendVerification($user);
            $mailer->sendRegistrationNotice($user);

            return $this->redirectToRoute('app_check_email', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('account/register.html.twig', ['form' => $form]);
    }

    #[Route('/registrieren/mail-verschickt', name: 'app_check_email', methods: ['GET'])]
    public function checkEmail(): Response
    {
        return $this->render('account/check_email.html.twig');
    }

    #[Route('/konto/bestaetigen', name: 'app_verify_email', methods: ['GET'])]
    public function verify(Request $request, UriSigner $uriSigner, UserRepository $users, EntityManagerInterface $entityManager): Response
    {
        $user = $uriSigner->checkRequest($request) ? $users->find($request->query->getString('id')) : null;
        if (null === $user || !hash_equals(AccountMailer::emailCheck($user->getEmail()), $request->query->getString('check'))) {
            return $this->render('account/verify_failed.html.twig', response: new Response(status: Response::HTTP_BAD_REQUEST));
        }

        $user->markVerified();
        $entityManager->flush();
        $this->addFlash('success', 'Deine E-Mail-Adresse ist bestätigt. Du kannst dich jetzt anmelden.');

        return $this->redirectToRoute('app_login');
    }

    #[Route('/konto/bestaetigung-anfordern', name: 'app_resend_verification', methods: ['GET', 'POST'])]
    public function resend(
        Request $request,
        UserRepository $users,
        AccountMailer $mailer,
        #[Autowire(service: 'limiter.account_mail')]
        RateLimiterFactoryInterface $accountMailLimiter,
    ): Response {
        $form = $this->createForm(EmailRequestType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $email = mb_strtolower(trim($form->get('email')->getData()));
            $user = $users->findOneByEmail($email);
            if (null !== $user && !$user->isVerified() && $accountMailLimiter->create($email)->consume()->isAccepted()) {
                $mailer->sendVerification($user);
            }

            // The same answer in every case, so that nobody learns which addresses are registered.
            return $this->redirectToRoute('app_check_email', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('account/resend.html.twig', ['form' => $form]);
    }
}
