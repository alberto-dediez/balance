<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Symfony\Form;

use App\Security\Application\SignatureEnvelope\Register\RegisterEnvelopeSignerRequest;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Infrastructure\Symfony\Form\Type\NotificationChannelType;
use App\Shared\Infrastructure\Symfony\Form\Type\LocaleType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;

/** @extends AbstractType<RegisterEnvelopeSignerRequest> */
class EnvelopeSignerType extends AbstractType
{
    public function __construct(
        private readonly bool $smsEnabled,
        private readonly bool $whatsappEnabled,
    ) {}

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => new TranslatableMessage('Nombre del firmante'),
                'required' => true,
            ])
            ->add('locale', LocaleType::class, [
                'label' => new TranslatableMessage('Idioma del firmante'),
                'required' => true,
            ])
            ->add('notificationChannel', NotificationChannelType::class, [
                'label' => new TranslatableMessage('Canal de notificación'),
                'required' => true,
            ])
            ->add('email', EmailType::class, [
                'label' => new TranslatableMessage('Email del firmante'),
                'required' => false,
                'empty_data' => null,
            ])
        ;

        if ($this->smsEnabled || $this->whatsappEnabled) {
            $builder->add('phone', TextType::class, [
                'label' => new TranslatableMessage('Teléfono del firmante'),
                'required' => false,
                'empty_data' => null,
            ]);
        }

        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $form = $event->getForm();
            $data = $event->getData();

            if (!$data instanceof RegisterEnvelopeSignerRequest) {
                return;
            }

            if (NotificationChannel::Email === $data->notificationChannel && empty($data->email)) {
                $form->get('email')->addError(new FormError('notification_channel.signer_email_required'));
            }

            if ((NotificationChannel::Sms === $data->notificationChannel || NotificationChannel::Whatsapp === $data->notificationChannel)
                && empty($data->phone)
                && $form->has('phone')) {
                $form->get('phone')->addError(new FormError('notification_channel.signer_phone_required'));
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RegisterEnvelopeSignerRequest::class,
        ]);
    }
}
