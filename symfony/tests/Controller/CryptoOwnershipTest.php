<?php

namespace App\Tests\Controller;

use App\Document\Crypto;
use App\Document\User;
use Doctrine\ODM\MongoDB\DocumentManager;
use MongoDB\BSON\ObjectId;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class CryptoOwnershipTest extends WebTestCase
{
    private ?DocumentManager $documentManager = null;
    private ?KernelBrowser $client = null;
    private array $userIds = [];
    private ?string $cryptoId = null;
    private array $originalEnvironment = [];

    protected function setUp(): void
    {
        parent::setUp();

        $uri = getenv('TEST_MONGODB_URI');
        if ($uri === false || $uri === '') {
            self::markTestSkipped('Set TEST_MONGODB_URI to an isolated test MongoDB instance.');
        }

        foreach (['MONGODB_URI' => $uri, 'MONGODB_DB' => 'crypto_tracker_test'] as $name => $value) {
            $this->originalEnvironment[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null];
            $_ENV[$name] = $_SERVER[$name] = $value;
        }

        $this->client = self::createClient();
        $this->documentManager = self::getContainer()->get('doctrine_mongodb.odm.document_manager');
        $suffix = bin2hex(random_bytes(12));
        $owner = (new User())->setEmail("owner-$suffix@example.test")->setPassword('unused');
        $otherUser = (new User())->setEmail("other-$suffix@example.test")->setPassword('unused');
        $crypto = (new Crypto())->setCoin('Bitcoin', 'BTC')->setPrice(50)->setQuantity(1);
        $crypto->setUser($owner);
        $crypto->setPurchaseDate(new \DateTimeImmutable('2025-01-01'));

        foreach ([$owner, $otherUser, $crypto] as $document) {
            $this->documentManager->persist($document);
        }
        $this->documentManager->flush();
        $this->userIds = [$owner->getId(), $otherUser->getId()];
        $this->cryptoId = $crypto->getId();
        $this->client->loginUser($otherUser);
    }

    protected function tearDown(): void
    {
        try {
            if ($this->documentManager !== null) {
                if ($this->cryptoId !== null) {
                    $this->documentManager->getDocumentCollection(Crypto::class)
                        ->deleteOne(['_id' => new ObjectId($this->cryptoId)]);
                }
                foreach ($this->userIds as $id) {
                    $this->documentManager->getDocumentCollection(User::class)
                        ->deleteOne(['_id' => new ObjectId($id)]);
                }
            }
        } finally {
            parent::tearDown();
            foreach ($this->originalEnvironment as $name => [$env, $server]) {
                if ($env === null) {
                    unset($_ENV[$name]);
                } else {
                    $_ENV[$name] = $env;
                }
                if ($server === null) {
                    unset($_SERVER[$name]);
                } else {
                    $_SERVER[$name] = $server;
                }
            }
        }
    }

    public function testAnotherUserCannotEditAHolding(): void
    {
        $this->client->request('GET', '/crypto/edit/'.$this->cryptoId);

        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/crypto/edit/'.$this->cryptoId, [
            'crypto' => ['crypto' => 'Ethereum', 'price' => '1', 'quantity' => '10'],
        ]);
        self::assertResponseStatusCodeSame(404);
        $this->documentManager->clear();
        $crypto = $this->documentManager->find(Crypto::class, $this->cryptoId);
        self::assertSame('Bitcoin', $crypto->getName());
        self::assertSame(50.0, $crypto->getPrice());
    }

    public function testOwnerCanOpenEditFormWithTheExistingCoinSelected(): void
    {
        $owner = $this->documentManager->find(User::class, $this->userIds[0]);
        $this->client->loginUser($owner);
        $this->client->request('GET', '/crypto/edit/'.$this->cryptoId);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select[name="crypto[crypto]"] option[value="Bitcoin"][selected]');
    }

    public function testAnotherUserCannotDeleteAHolding(): void
    {
        $owner = $this->documentManager->find(User::class, $this->userIds[0]);
        $this->client->loginUser($owner);
        $crawler = $this->client->request('GET', '/crypto/list');
        $form = $crawler->filter('form[action="/crypto/delete/'.$this->cryptoId.'"]')->form();
        $otherUser = $this->documentManager->find(User::class, $this->userIds[1]);
        $this->client->loginUser($otherUser);
        $this->client->submit($form);

        self::assertResponseRedirects('/crypto/list');
        $this->documentManager->clear();
        self::assertNotNull($this->documentManager->find(Crypto::class, $this->cryptoId));
    }

    public function testDeleteRejectsGetAndInvalidCsrfTokens(): void
    {
        $owner = $this->documentManager->find(User::class, $this->userIds[0]);
        $this->client->loginUser($owner);

        $this->client->request('GET', '/crypto/delete/'.$this->cryptoId);
        self::assertResponseStatusCodeSame(405);
        $this->client->request('POST', '/crypto/delete/'.$this->cryptoId);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/crypto/delete/'.$this->cryptoId, ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $this->documentManager->clear();
        self::assertNotNull($this->documentManager->find(Crypto::class, $this->cryptoId));
    }

    public function testOwnerCanDeleteWithTheFormToken(): void
    {
        $owner = $this->documentManager->find(User::class, $this->userIds[0]);
        $this->client->loginUser($owner);
        $crawler = $this->client->request('GET', '/crypto/list');
        $form = $crawler->filter('form[action="/crypto/delete/'.$this->cryptoId.'"]')->form();
        $this->client->submit($form);

        self::assertResponseRedirects('/crypto/list');
        $this->documentManager->clear();
        self::assertNull($this->documentManager->find(Crypto::class, $this->cryptoId));
    }
}
