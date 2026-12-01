<?php

namespace App\Controller;

use App\Entity\Reservation;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class MakeReservationController extends AbstractController
{
    public function new(Request $request)
    {
        $reservation = new Reservation();
        $form = $this->createFormBuilder($reservation)
                     ->add('dateHeure', DateType::class)
                     ->add('nbPlace', NumberType::class)
                     ->add('tablePrete', CheckboxType::class)
                     ->add('resaConfirmee', CheckboxType::class)
                     ->add('client')
                     ->add('tableResa')
                     ->add('user')
                     ->add('is_terminee')
                     ->add('save', SubmitType::class, ['label' => 'Réserver'])
                     ->getForm();
    }
}
