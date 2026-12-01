<?php

namespace App\Support;

use RuntimeException;

/**
 * Een bedrijfsregel staat de actie niet toe. De boodschap is bedoeld voor
 * de gebruiker en wordt als foutmelding getoond.
 */
class RuleViolation extends RuntimeException {}
