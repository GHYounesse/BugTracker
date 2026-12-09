<?php

namespace App\Security;

/**
 * The sign-in-and-look-around accounts created by app:seed-demo-data and offered on
 * the landing page.
 * 
 */
final class DemoAccounts
{
    public const PASSWORD = 'password123';

    public const ACCOUNTS = [
        'demo.admin' => [
            'role' => 'Site admin',
            'about' => 'Runs the whole workspace.',
            'level' => 4,
            'can' => ['See and edit every project and issue', 'Manage users, roles and categories', 'Deactivate accounts and reset roles'],
            'cannot' => ['Nothing is hidden from this seat'],
            'tryIt' => 'Open Users in the top bar and look at who has which role.',
        ],
        'demo.owner' => [
            'role' => 'Project admin',
            'about' => 'Owns Marketing Website and RBAC Demo Project.',
            'level' => 3,
            'can' => ['Edit or delete their projects', 'Add, remove and re-role members', 'Manage every issue inside them'],
            'cannot' => ['See projects they were not added to', 'Open the Users page'],
            'tryIt' => 'Open RBAC Demo Project and change a member\'s role.',
        ],
        'demo.manager' => [
            'role' => 'Project manager',
            'about' => 'Keeps RBAC Demo Project moving.',
            'level' => 2,
            'can' => ['Accept, assign, process and close issues', 'Edit the project\'s details'],
            'cannot' => ['Add or remove members', 'Delete the project'],
            'tryIt' => 'Open an issue and move it to Accepted.',
        ],
        'demo.member' => [
            'role' => 'Project member',
            'about' => 'Reports and discusses issues in RBAC Demo Project.',
            'level' => 1,
            'can' => ['Read every issue in the project', 'Report issues and comment', 'Edit issues they reported or own'],
            'cannot' => ['Change the status workflow', 'Edit other people\'s issues'],
            'tryIt' => 'Compare an issue you reported with one you did not.',
        ],
        'demo.guest' => [
            'role' => 'No project access',
            'about' => 'Signed up, but nobody has added them anywhere yet.',
            'level' => 0,
            'can' => ['Sign in and edit their own profile'],
            'cannot' => ['See any project or issue until added to one'],
            'tryIt' => 'Open the dashboard. It is empty on purpose.',
        ],
    ];

    public static function isDemo(?string $username): bool
    {
        return $username !== null && isset(self::ACCOUNTS[$username]);
    }
}
