<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Document\Crypto;
use App\Document\User;
use App\Form\CryptoType;
use Doctrine\ODM\MongoDB\DocumentManager;

#[Route('/crypto')]

class CryptoController extends AbstractController
{
    private array $cryptoChoices;

    public function __construct(
        #[Autowire('%app.crypto%')] array $cryptoChoices,
        private DocumentManager $documentManager,
    ) {
        $this->cryptoChoices = $cryptoChoices;
    }

    #[Route('/add', name: 'add_crypto')]
    #[IsGranted('ROLE_USER')]
    public function addCrypto(Request $request): Response 
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('A user account is required to add cryptocurrency.');
        }

        $crypto = new Crypto();

        $form = $this->createForm(CryptoType::class, $crypto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $key = $form->get('crypto')->getData();
            $coin = $this->cryptoChoices[$key];
            $crypto->setCoin($coin['name'], $coin['cryptoCurrency']);

            $this->documentManager->persist($crypto);
            $this->documentManager->flush();

            return $this->redirectToRoute('app_dashboard');
        }

        return $this->render('crypto/add.html.twig', [
            'form' => $form->createView(),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/list', name: 'list_crypto')]
    #[IsGranted('ROLE_USER')]
    public function listCrypto(Request $request): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('A user account is required to view cryptocurrencies.');
        }

        $repository = $this->documentManager->getRepository(Crypto::class);
        $total = $repository->createQueryBuilder()
            ->field('user')->equals($user)
            ->count()
            ->getQuery()
            ->execute();
        $pageSize  = 10;
        $pageCount = max(1, (int) ceil($total / $pageSize));
        $page      = min(max(1, $request->query->getInt('page', 1)), $pageCount);
        $cryptos   = $repository->findBy(['user' => $user], ['id' => 'ASC'], $pageSize, ($page - 1) * $pageSize);

        return $this->render('crypto/list.html.twig', [
            'cryptos'   => $cryptos,
            'page'      => $page,
            'pageCount' => $pageCount,
        ]);
    }

    #[Route('/edit/{id}', name: 'edit_crypto')]
    #[IsGranted('ROLE_USER')]
    public function editCrypto(string $id, Request $request): Response 
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('A user account is required to edit cryptocurrency.');
        }

        $crypto = $this->documentManager->getRepository(Crypto::class)->find($id);
        if (!$crypto || $crypto->getUser() !== $user) {
            throw $this->createNotFoundException('Cryptocurrency not found.');
        }

        $form = $this->createForm(CryptoType::class, $crypto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $key = $form->get('crypto')->getData();
            $coin = $this->cryptoChoices[$key];
            $crypto->setCoin($coin['name'], $coin['cryptoCurrency']);

            $this->documentManager->flush();

            return $this->redirectToRoute('list_crypto');
        }

        return $this->render('crypto/edit.html.twig', [
            'form' => $form->createView(),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/delete/{id}', name: 'delete_crypto', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function deleteCrypto(string $id, Request $request): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('A user account is required to delete cryptocurrency.');
        }

        if (!$this->isCsrfTokenValid('delete'.$id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $crypto = $this->documentManager->getRepository(Crypto::class)->find($id);
        if ($crypto && $crypto->getUser() === $user) {
            $this->documentManager->remove($crypto);
            $this->documentManager->flush();
        }

        return $this->redirectToRoute('list_crypto');
    }


}