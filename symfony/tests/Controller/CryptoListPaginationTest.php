<?php

namespace App\Tests\Controller;

use App\Controller\CryptoController;
use App\Document\Crypto;
use App\Document\User;
use Doctrine\ODM\MongoDB\DocumentManager;
use Doctrine\ODM\MongoDB\Iterator\IterableResult;
use Doctrine\ODM\MongoDB\Query\Builder;
use Doctrine\ODM\MongoDB\Repository\DocumentRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\UserInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

class CryptoListPaginationTest extends TestCase
{
    #[DataProvider('pageCases')]
    public function testListsOnlyTheRequestedUsersPage(int $total, int $requestedPage, int $expectedPage, int $pageCount, int $offset): void
    {
        $user = new User();
        $query = $this->createMock(IterableResult::class);
        $query->expects(self::once())->method('execute')->willReturn($total);
        $builder = $this->createMock(Builder::class);
        $builder->expects(self::once())->method('field')->with('user')->willReturnSelf();
        $builder->expects(self::once())->method('equals')->with($user)->willReturnSelf();
        $builder->expects(self::once())->method('count')->willReturnSelf();
        $builder->expects(self::once())->method('getQuery')->willReturn($query);
        $repository = $this->createMock(DocumentRepository::class);
        $repository->expects(self::once())->method('createQueryBuilder')->willReturn($builder);
        $repository->expects(self::once())->method('findBy')
            ->with(['user' => $user], ['id' => 'ASC'], 10, $offset)
            ->willReturn([]);
        $manager = $this->createMock(DocumentManager::class);
        $manager->expects(self::once())->method('getRepository')->with(Crypto::class)->willReturn($repository);

        $controller = new class([], $manager, $user) extends CryptoController {
            public array $parameters = [];

            public function __construct(array $choices, DocumentManager $manager, private User $user)
            {
                parent::__construct($choices, $manager);
            }

            protected function getUser(): ?UserInterface
            {
                return $this->user;
            }

            protected function render(string $view, array $parameters = [], ?Response $response = null): Response
            {
                $this->parameters = $parameters;
                return new Response();
            }
        };

        $controller->listCrypto(new Request(['page' => $requestedPage]));

        self::assertSame($expectedPage, $controller->parameters['page']);
        self::assertSame($pageCount, $controller->parameters['pageCount']);
    }

    public static function pageCases(): iterable
    {
        yield 'empty list' => [0, 1, 1, 1, 0];
        yield 'single page' => [10, 1, 1, 1, 0];
        yield 'second page' => [12, 2, 2, 2, 10];
        yield 'page beyond end' => [12, 99, 2, 2, 10];
        yield 'page below start' => [12, -1, 1, 2, 0];
    }

    public function testListRendersPageLinksAndOnlyTheProvidedRows(): void
    {
        $twig = new Environment(new ChainLoader([
            new ArrayLoader(['base.html.twig' => '{% block body %}{% endblock %}']),
            new FilesystemLoader(dirname(__DIR__, 2).'/templates'),
        ]), ['strict_variables' => true]);
        $twig->addFunction(new TwigFunction('path', static fn (string $route, array $parameters = []): string => '/'.$route.'?'.http_build_query($parameters)));
        $twig->addFunction(new TwigFunction('csrf_token', static fn (string $id): string => 'token'));

        $crypto = ['id' => '1', 'name' => 'Bitcoin', 'cryptoCurrency' => 'BTC', 'price' => 10, 'quantity' => 1, 'purchaseDate' => new \DateTimeImmutable('2024-01-01')];
        $firstPage = $twig->render('crypto/list.html.twig', ['cryptos' => array_fill(0, 10, $crypto), 'page' => 1, 'pageCount' => 2]);
        self::assertSame(10, substr_count($firstPage, '<tr class="border-t'));
        self::assertStringContainsString('Page 1 of 2', $firstPage);
        self::assertStringContainsString('href="/list_crypto?page=2">Next</a>', $firstPage);

        $secondPage = $twig->render('crypto/list.html.twig', ['cryptos' => [$crypto, $crypto], 'page' => 2, 'pageCount' => 2]);
        self::assertSame(2, substr_count($secondPage, '<tr class="border-t'));
        self::assertStringContainsString('href="/list_crypto?page=1">Previous</a>', $secondPage);

        $singlePage = $twig->render('crypto/list.html.twig', ['cryptos' => [], 'page' => 1, 'pageCount' => 1]);
        self::assertStringNotContainsString('Cryptocurrency list pagination', $singlePage);
        self::assertStringContainsString('No cryptocurrencies to edit.', $singlePage);
    }
}
