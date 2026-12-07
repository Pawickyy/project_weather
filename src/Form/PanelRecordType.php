<?php

namespace App\Form;

use App\Panel\Section;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{CheckboxType, ChoiceType, DateTimeType, EmailType, NumberType, PasswordType, TextType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class PanelRecordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $required = ['constraints' => [new Assert\NotBlank(), new Assert\Length(max: 200)]];
        $section = $options['section'];
        if (Section::Users === $section) {
            $builder->add('email', EmailType::class, ['label' => 'E-mail', 'constraints' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 254)]])
                ->add('name', TextType::class, ['label' => 'Nazwa użytkownika'] + $required)
                ->add('role', ChoiceType::class, ['label' => 'Uprawnienia', 'choices' => ['Meteorolog' => 'meteorologist', 'Administrator' => 'admin']])
                ->add('password', PasswordType::class, ['label' => $options['editing'] ? 'Nowe hasło (opcjonalnie)' : 'Hasło', 'required' => !$options['editing'], 'constraints' => $options['editing'] ? [new Assert\Length(min: 12, max: 72)] : [new Assert\NotBlank(), new Assert\Length(min: 12, max: 72)], 'attr' => ['autocomplete' => 'new-password']]);
        } else {
            if (Section::Stations === $section) {
                $builder->add('code', TextType::class, ['label' => 'Kod stacji'] + $required);
            } else {
                $builder->add('place_name', TextType::class, ['label' => 'Miejscowość'] + $required)
                    ->add('forecast_at', DateTimeType::class, ['label' => 'Termin prognozy (czas polski)', 'widget' => 'single_text', 'input' => 'datetime_immutable', 'view_timezone' => 'Europe/Warsaw', 'constraints' => [new Assert\NotNull()]]);
            }
            $this->number($builder, 'latitude', 'Szerokość geograficzna', -90, 90);
            $this->number($builder, 'longitude', 'Długość geograficzna', -180, 180);
            if (Section::Stations === $section) {
                $builder->add('elevation_m', NumberType::class, ['label' => 'Wysokość (m n.p.m.)', 'required' => false]);
            } else {
                $this->number($builder, 'temperature_c', 'Temperatura (°C)');
                $this->number($builder, 'humidity_percent', 'Wilgotność (%)', 0, 100);
                $this->number($builder, 'wind_kmh', 'Wiatr (km/h)', 0);
                $this->number($builder, 'precipitation_mm', 'Opady (mm)', 0);
            }
        }
        if (Section::Forecasts !== $section) {
            $builder->add('active', CheckboxType::class, ['label' => 'Aktywne', 'required' => false]);
        }
    }

    private function number(FormBuilderInterface $builder, string $name, string $label, ?float $min = null, ?float $max = null): void
    {
        $constraints = [new Assert\NotNull()];
        if (null !== $min || null !== $max) {
            $constraints[] = new Assert\Range(min: $min, max: $max);
        }
        $builder->add($name, NumberType::class, ['label' => $label, 'scale' => 8, 'html5' => true, 'attr' => ['step' => 'any'], 'constraints' => $constraints]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('section')->setAllowedTypes('section', Section::class);
        $resolver->setDefaults(['editing' => false, 'csrf_token_id' => 'panel_record']);
    }
}
