<?php

/*
| Private financial workspace routes (prefix /my, names workspace.*), added module by module. Each route uses
| 'permission:<module>.<action>' and loads records with ->ownedBy($request->user()) so another user's record is
| simply not found (404). No administrative permission reaches these records.
*/
