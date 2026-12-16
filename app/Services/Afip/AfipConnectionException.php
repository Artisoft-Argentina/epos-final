<?php

namespace App\Services\Afip;

/** ARCA no respondió, o respondió algo ilegible: no se sabe si procesó el pedido. */
class AfipConnectionException extends \RuntimeException {}
