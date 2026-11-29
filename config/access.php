<?php

return [
    'allowed_emails' => array_values(array_filter(
        array_map(
            'trim',
            explode(',', env('INTERNAL_ALLOWED_EMAILS', ''))
        )
    )),
];