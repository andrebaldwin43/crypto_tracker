<?php

namespace App\Tests\Form;

use App\Document\Crypto;
use App\Document\User;
use App\Form\CryptoType;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Validator\Validation;

class CryptoTypeTest extends TestCase
{
    public function testExistingCoinIsSelectedAndCanBeChanged(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new User());
        $factory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addExtension(new PreloadedExtension([new CryptoType([
                'Bitcoin' => ['name' => 'Bitcoin', 'cryptoCurrency' => 'BTC'],
                'Ethereum' => ['name' => 'Ethereum', 'cryptoCurrency' => 'ETH'],
            ], $security)], []))
            ->getFormFactory();

        $newForm = $factory->create(CryptoType::class, new Crypto());
        self::assertNull($newForm->get('crypto')->getData());

        $crypto = (new Crypto())->setCoin('Ethereum', 'ETH');
        $form = $factory->create(CryptoType::class, $crypto);
        self::assertSame('Ethereum', $form->get('crypto')->getData());

        $form->submit([
            'crypto' => 'Bitcoin',
            'quantity' => '2',
            'price' => '10',
            'purchaseDate' => '2025-01-01',
        ]);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertSame('Bitcoin', $form->get('crypto')->getData());
        self::assertSame(2.0, $crypto->getQuantity());
    }
}
