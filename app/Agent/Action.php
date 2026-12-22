<?php

namespace App\Agent;

/** Everything the agent may propose. There is no "other": what is not here cannot happen. */
enum Action: string
{
    case ConvertToNumber = 'convert_to_number';
    case AskPerson = 'ask_person';
    case Resend = 'resend';
    case Wait = 'wait';
    case AskSender = 'ask_sender';
    case DoNothing = 'do_nothing';

    /** The two that Testigo can carry out itself, once a person agrees. */
    public function runsHere(): bool
    {
        return $this === self::ConvertToNumber || $this === self::Resend;
    }
}
