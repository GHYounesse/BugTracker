<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\RegistrationFormType;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use App\Security\DemoAccounts;

class AuthController extends AbstractController
{
    #[Route('/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils, Request $request): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        return $this->render('login/index.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername()
                ?: (DemoAccounts::isDemo($request->query->getString('demo')) ? $request->query->getString('demo') : ''),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    #[Route('/logout', name: 'app_logout', methods: ['POST'])]
    public function logout(): void
    {
        // controller can be blank: it will never be called! The logout
        // is intercepted by the "logout" key on the firewall in security.yaml.
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }

    #[Route('/register', name: 'app_register')]
    public function register(Request $request, UserPasswordHasherInterface $userPasswordHasher, EntityManagerInterface $entityManager): Response
    {
        $user = new User();
        $form = $this->createForm(RegistrationFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword(
                $userPasswordHasher->hashPassword($user, $form->get('plainPassword')->getData())
            );

            try {
                $entityManager->persist($user);
                $entityManager->flush();

                return $this->redirectToRoute('app_login');
            } catch (UniqueConstraintViolationException $e) {
                $field = str_contains($e->getMessage(), 'Key (email)') ? 'email' : 'username';
                $form->get($field)->addError(new FormError(
                    $field === 'email'
                        ? 'There is already an account with this email'
                        : 'There is already an account with this username'
                ));
            }
        }

        return $this->render('registration/register.html.twig', [
            'registrationForm' => $form->createView(),
        ]);
    }

    /**
     * Live availability check for the registration form. Public on purpose
     */
    #[Route('/register/check-username', name: 'app_register_check_username', methods: ['GET'])]
    public function checkUsername(
        Request $request,
        UserRepository $users,
        #[Autowire(service: 'limiter.username_check')] RateLimiterFactory $usernameCheckLimiter,
    ): JsonResponse {
        $limit = $usernameCheckLimiter->create($request->getClientIp() ?? 'unknown')->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(['error' => 'rate_limited'], Response::HTTP_TOO_MANY_REQUESTS, [
                'Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()),
            ]);
        }

        $username = trim((string) $request->query->get('u', ''));
        $length = mb_strlen($username);
        // Same bounds as the User entity: don't answer for what could never be valid.
        if ($length < 3 || $length > 180) {
            return $this->noStore(new JsonResponse(['available' => null]));
        }

        if ($users->findTakenUsernames([$username]) === []) {
            return $this->noStore(new JsonResponse(['available' => true]));
        }

        return $this->noStore(new JsonResponse([
            'available' => false,
            'suggestions' => $this->suggestUsernames($username, $users),
        ]));
    }

    /**
     * Up to three free variations of a taken username.
     *
     * @return string[]
     */
    private function suggestUsernames(string $taken, UserRepository $users): array
    {
        $base = mb_substr($taken, 0, 170);
        $candidates = [];
        while (count($candidates) < 9) {
            $candidates[] = match (count($candidates) % 3) {
                0 => $base.random_int(10, 99),
                1 => $base.'_'.random_int(1, 999),
                default => $base.random_int(100, 999),
            };
            $candidates = array_values(array_unique($candidates));
        }

        $free = array_values(array_diff($candidates, $users->findTakenUsernames($candidates)));

        return array_slice($free, 0, 3);
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
