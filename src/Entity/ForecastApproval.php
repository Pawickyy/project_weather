<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'forecast_approvals')]
class ForecastApproval
{
    #[ORM\Id]
    #[ORM\Column]
    private int $forecastId;
}
