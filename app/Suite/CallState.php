<?php

namespace App\Suite;

/** What came of a call to another app of the suite. Only Ok has an answer; the others are normal states, not errors. */
enum CallState: string
{
    case Ok = 'ok';

    /** The session has no usable token, or the other app did not accept it: sign in again. */
    case SignIn = 'sign_in';

    /** The person has no role in the other app. */
    case Forbidden = 'forbidden';

    /** The other app's version does not have the endpoint. */
    case Unsupported = 'unsupported';

    /** The other app did not answer, or answered something else. */
    case Unreachable = 'unreachable';
}
