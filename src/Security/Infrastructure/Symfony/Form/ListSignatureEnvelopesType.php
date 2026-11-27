<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Symfony\Form;

use App\Security\Application\SignatureEnvelope\List\ListSignatureEnvelopesRequest;
use App\Security\Infrastructure\Symfony\Form\Type\SignatureEnvelopeStatusType;
use App\Shared\Infrastructure\Symfony\Form\BaseFilterType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;

class ListSignatureEnvelopesType extends BaseFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('status', SignatureEnvelopeStatusType::class, [
                'label' => new TranslatableMessage('Estado'),
                'required' => false,
            ])
        ;

        parent::buildForm($builder, $options);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ListSignatureEnvelopesRequest::class,
        ]);
    }
}
