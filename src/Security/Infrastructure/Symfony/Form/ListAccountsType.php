<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Symfony\Form;

use App\Security\Application\Account\List\ListAccountsRequest;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountType;
use App\Security\Infrastructure\Symfony\Form\Type\ConsultantAccountChoiceType;
use App\Shared\Infrastructure\Symfony\Form\BaseFilterType;
use App\Shared\Infrastructure\Symfony\Form\DataTransformer\AggregateRootIdTransformer;
use App\Shared\Infrastructure\Symfony\Form\Type\BooleanType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;

class ListAccountsType extends BaseFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => new TranslatableMessage('Nombre'),
                'required' => false,
            ])
            ->add('active', BooleanType::class, [
                'label' => new TranslatableMessage('Activa'),
                'placeholder' => new TranslatableMessage('Todos los estados'),
                'required' => false,
            ])
            ->add('type', EnumType::class, [
                'class' => AccountType::class,
                'label' => new TranslatableMessage('Tipo de cuenta'),
                'required' => false,
                'placeholder' => new TranslatableMessage('Todos los tipos'),
                'choice_translation_domain' => 'accountType',
            ])
            ->add('consultantAccountId', ConsultantAccountChoiceType::class, [
                'label' => new TranslatableMessage('Consultora'),
                'placeholder' => new TranslatableMessage('Todas las consultoras'),
                'required' => false,
            ])
            ->add('distributor', BooleanType::class, [
                'label' => new TranslatableMessage('Es distribuidora'),
                'placeholder' => new TranslatableMessage('Distribuidoras y no distribuidoras'),
                'required' => false,
            ])
        ;

        $builder->get('consultantAccountId')->addModelTransformer(
            new AggregateRootIdTransformer(AccountId::class),
        );

        parent::buildForm($builder, $options);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ListAccountsRequest::class,
        ]);
    }
}
