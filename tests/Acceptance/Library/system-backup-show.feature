Feature:
    Only super admins can see the detail of a system backup

    Scenario: As super admin I see the detail of a backup with errors
        Given user "super@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given a system backup "0199f3b2-0000-7000-8000-0000000000b1" started 1 days ago that completed with the failures:
            | subject           | message            |
            | var/uploads/a.pdf | Permission denied  |
            | secrets           | Missing APP_SECRET |
        When I am logged as "super@dediez.software"
        When I go to "/es/admin/system-backups/0199f3b2-0000-7000-8000-0000000000b1"
        Then the response status should be 200
        Then I see a text "Completada con errores"
        Then I see a text "Errores"
        Then I see a text "var/uploads/a.pdf"
        Then I see a text "Permission denied"
        Then I see a text "Secretos"
        Then I see a text "Missing APP_SECRET"
        Then I see a text "Disco local"
        Then I see a text "/backups/system"

    Scenario: As super admin I see the only error of an old backup
        Given user "super@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given a system backup "0199f3b2-0000-7000-8000-0000000000b2" with status "CompletedWithErrors" started 3 days ago
        When I am logged as "super@dediez.software"
        When I go to "/es/admin/system-backups/0199f3b2-0000-7000-8000-0000000000b2"
        Then the response status should be 200
        Then I see a text "a file failed"
        Then I see a text "anterior al registro detallado de errores"

    Scenario: As super admin I do not see the errors card of a backup without errors
        Given user "super@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given a system backup "0199f3b2-0000-7000-8000-0000000000b3" with status "Completed" started 3 days ago
        When I am logged as "super@dediez.software"
        When I go to "/es/admin/system-backups/0199f3b2-0000-7000-8000-0000000000b3"
        Then the response status should be 200
        Then I see a text "Completada"
        Then I do not see a text "Errores"

    Scenario: A real system backup stores every error and the destination
        Given user "super@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given a system backup with status "Completed" started 100 days ago
        Given the system backup storage fails to delete
        Given I am the system
        When command "library:system-backup:run" is executed
        When I am logged as "super@dediez.software"
        When I go to the detail of the latest system backup
        Then the response status should be 200
        Then I see a text "Completada con errores"
        Then I see a text "Purga"
        Then I see a text "Unable to delete"
        Then I see a text "var/backups/system"

    Scenario: As super admin I see that a backup is still running
        Given user "super@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given a running system backup "0199f3b2-0000-7000-8000-0000000000b4" started 0 days ago
        When I am logged as "super@dediez.software"
        When I go to "/es/admin/system-backups/0199f3b2-0000-7000-8000-0000000000b4"
        Then the response status should be 200
        Then I see a text "En curso"
        Then I see a text "La copia está en curso"
        Then I see a text "---"

    Scenario: As super admin I am warned that only the first errors are stored
        Given user "super@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given a system backup "0199f3b2-0000-7000-8000-0000000000b5" started 1 days ago that completed with 100 failures
        When I am logged as "super@dediez.software"
        When I go to "/es/admin/system-backups/0199f3b2-0000-7000-8000-0000000000b5"
        Then the response status should be 200
        Then I see a text "var/uploads/file-100.pdf"
        Then I see a text "Solo se guardan los primeros 100 errores; el resto está en el log de la aplicación"

    Scenario: As admin I can't see the detail of a system backup
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given a system backup "0199f3b2-0000-7000-8000-0000000000b1" with status "Completed" started 3 days ago
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/system-backups/0199f3b2-0000-7000-8000-0000000000b1"
        Then the response status should be 403

    Scenario: As super admin I get a not found for an unknown system backup
        Given user "super@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        When I am logged as "super@dediez.software"
        When I go to "/es/admin/system-backups/0199f3b2-0000-7000-8000-0000000000b9"
        Then the response status should be 404

    Scenario: As super admin I get a not found for a malformed system backup id
        Given user "super@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        When I am logged as "super@dediez.software"
        When I go to "/es/admin/system-backups/not-an-id"
        Then the response status should be 404
