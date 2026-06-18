<?php

namespace App\Enums;

/**
 * Lifecycle status of a Form.
 *
 * Fase 1 only assigns the Draft value; Published, Paused and Closed are
 * reserved for the publishing flow that arrives in Fase 2.
 */
enum FormStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Paused = 'paused';
    case Closed = 'closed';
}
