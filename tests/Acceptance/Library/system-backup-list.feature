Feature:
    Only super admins can see the system backups

    Scenario: As super admin I see the system backups with their status
        Given user "super@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given a system backup with status "Completed" started 100 days ago
        Given a system backup "0199f3b2-0000-7000-8000-0000000000a1" with status "Failed" started 2 days ago
        Given I am the system
        When command "library:system-backup:run" is executed
        When I am logged as "super@dediez.software"
        When I go to "/es/admin/system-backups"
        Then the response status should be 200
        Then I see a table with 4 rows
        Then I see a text "Completada"
        Then I see a text "Fallida"
        Then I see a text "Purgada"
        Then I see a text "admin/system-backups/0199f3b2-0000-7000-8000-0000000000a1"
        Then I do not see a text "La copia de seguridad del sistema está desactivada"

    Scenario: As super admin I can filter the system backups by status
        Given user "super@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given a system backup with status "Completed" started 3 days ago
        Given a system backup with status "Failed" started 2 days ago
        When I am logged as "super@dediez.software"
        When I go to "/es/admin/system-backups"
        When I filter by "status" with "Failed"
        Then the response status should be 200
        Then I see a table with 2 rows
        Then I see a text "<b>Fallida</b>"
        Then I do not see a text "<b>Completada</b>"

    Scenario: As super admin I see the entry in the menu
        Given user "super@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        When I am logged as "super@dediez.software"
        When I go to "/es/admin/emails"
        Then I see a text "Copias de seguridad"

    Scenario: As admin I can't list the system backups nor see the menu entry
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/library/media"
        Then I do not see a text "admin/system-backups"
        When I go to "/es/admin/system-backups"
        Then the response status should be 403
