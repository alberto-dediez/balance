<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Symfony\Form;

use App\Security\Application\SignatureEnvelope\Register\RegisterEnvelopeSignerRequest;
use App\Security\Application\SignatureEnvelope\Register\RegisterSignatureEnvelopeRequest;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotNull;

/** @extends AbstractType<RegisterSignatureEnvelopeRequest> */
class RegisterSignatureEnvelopeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('documentToSignFile', FileType::class, [
                'label' => new TranslatableMessage('Documento a firmar (PDF)'),
                'required' => true,
                'mapped' => false,
                'constraints' => [
                    new NotNull(message: 'Por favor, selecciona un fichero.'),
                    new File(
                        mimeTypes: ['application/pdf'],
                        mimeTypesMessage: 'Por favor, sube un fichero PDF válido.',
                    ),
                ],
            ])
            ->add('signers', CollectionType::class, [
                'label' => false,
                'entry_type' => EnvelopeSignerType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'prototype' => true,
                'error_bubbling' => false,
                'constraints' => [
                    new Count(min: 1, max: SignatureEnvelope::MAX_SIGNERS),
                ],
            ])
            ->add('otpRequired', CheckboxType::class, [
                'label' => new TranslatableMessage('Requerir verificación OTP'),
                'required' => false,
            ])
            ->add('register', SubmitType::class, [
                'label' => new TranslatableMessage('Registrar'),
            ])
        ;

        $builder->get('signers')->addModelTransformer(new CallbackTransformer(
            static fn(?array $signers): array => $signers ?? [],
            static fn(?array $signers): array => array_values(array_filter(
                $signers ?? [],
                static fn(mixed $signer): bool => $signer instanceof RegisterEnvelopeSignerRequest,
            )),
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RegisterSignatureEnvelopeRequest::class,
        ]);
    }
}
