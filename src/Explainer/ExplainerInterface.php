<?php

declare(strict_types=1);

namespace Pszewczyk\CronExplainer\Explainer;

use Pszewczyk\CronExplainer\Model\CronExpression;

interface ExplainerInterface
{
    public function explain(CronExpression $expression): string;
}
