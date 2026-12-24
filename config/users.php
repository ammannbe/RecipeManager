<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Shared cookbooks of a deleted user
    |--------------------------------------------------------------------------
    |
    | What App\Services\UserDeletion (AccountManager user.deleted) does with the
    | deleted user's cookbooks that are shared with other users (cookbook
    | members or members of a household the cookbook is shared with):
    |
    | "delete" (default): deleted with all their recipes and photos, like every
    | other cookbook of the user.
    | "transfer": handed over to another member with access (highest grant
    | first, then personal membership before household access, then the
    | longest access, then the lowest user id); the user's recipes in it move
    | to the new owner. Cookbooks without such a member (also public ones
    | nobody else has access to) and cookbooks in the trash are deleted.
    |
    | Private (unshared) cookbooks and recipes without cookbook are always deleted.
    |
    | This is the default only: the deleting admin's choice wins (the optional
    | `shared_content` transfer|delete of user.deleted, or the radio of
    | "Delete account permanently" on the author page); see UserDeletion::mode().
    |
    */

    'deletion' => [
        'shared_cookbooks' => env('USER_DELETION_SHARED_HANDOVER', 'delete'),
    ],

];
