Feature:
    A daily system backup copies the database, the secrets and the files outside the library

    Scenario: The system backup copies the files, the secrets and the database
        Given file "signatures/behat/signed.pdf" with content "signed document" exists in the uploads directory
        Given I am the system
        When command "library:system-backup:run" is executed
        Then Is Executed Successfully
        Then the command output shows 0 for "ficheros con error"
        Then I want to see "Completed" in command output
        Then the system backup storage contains a database dump
        Then the system backup storage contains file "signatures/behat/signed.pdf"

    Scenario: A second system backup copies no file
        Given file "signatures/behat/signed.pdf" with content "signed document" exists in the uploads directory
        Given I am the system
        When command "library:system-backup:run" is executed
        When command "library:system-backup:run" is executed
        Then Is Executed Successfully
        Then the command output shows 0 for "ficheros copiados"
        Then the system backup storage contains a database dump

    Scenario: An unavailable storage fails the system backup and warns the super admins
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given file "signatures/behat/signed.pdf" with content "signed document" exists in the uploads directory
        Given the system backup storage is unavailable
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/admin/system-backups"
        Given I am the system
        When command "library:system-backup:run" is executed
        Then I expect status code 1
        Then I want to see "Failed" in command output
        Then user "superadmin@dediez.software" has 1 notifications with subject "La copia de seguridad del sistema ha fallado"
        Then user "admin@dediez.software" has 0 notifications with subject "La copia de seguridad del sistema ha fallado"

    Scenario: A failed database dump fails the system backup and warns the super admins
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given the database dump fails
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/admin/system-backups"
        Given I am the system
        When command "library:system-backup:run" is executed
        Then I expect status code 1
        Then I want to see "Failed" in command output
        Then I want to see "mysqldump: command not found" in command output
        Then user "superadmin@dediez.software" has 1 notifications with subject "La copia de seguridad del sistema ha fallado"

    Scenario: A failed purge completes with errors and warns once
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given a system backup with status "Completed" started 100 days ago
        Given the system backup storage fails to delete
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/admin/system-backups"
        Given I am the system
        When command "library:system-backup:run" is executed
        Then I expect status code 1
        Then I want to see "CompletedWithErrors" in command output
        Then the command output shows 0 for "volcados purgados"
        Then the system backup storage contains a database dump
        Then user "superadmin@dediez.software" has 1 notifications with subject "La copia de seguridad del sistema ha fallado"

    Scenario: The purge removes the expired dumps and keeps the first of each month
        Given a system backup with status "Completed" started 100 days ago
        Given a system backup with status "Completed" started 45 days ago
        Given I am the system
        When command "library:system-backup:run" is executed
        Then Is Executed Successfully
        Then the command output shows 1 for "volcados purgados"

    Scenario: The system backup skips the excluded directories
        Given file "signatures/behat/signed.pdf" with content "signed document" exists in the uploads directory
        Given file "system-backup-excluded/run.log" with content "temporary" exists in the uploads directory
        Given I am the system
        When command "library:system-backup:run" is executed
        Then Is Executed Successfully
        Then the system backup storage contains file "signatures/behat/signed.pdf"
        Then the system backup storage does not contain file "system-backup-excluded/run.log"

    Scenario: The events log shows a summary of a completed system backup with errors
        Given user "super@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given a system backup with status "Completed" started 100 days ago
        Given the system backup storage fails to delete
        When I am logged as "super@dediez.software"
        When I go to "/es/admin/system-backups"
        Given I am the system
        When command "library:system-backup:run" is executed
        When I go to "/es/admin/events"
        Then the response status should be 200
        Then I see a text "Copia de seguridad del sistema terminada con el estado «Completada»: "
        Then I do not see a text "failures: Array"

    Scenario: The events log shows a summary of a failed system backup
        Given user "super@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given the database dump fails
        When I am logged as "super@dediez.software"
        When I go to "/es/admin/system-backups"
        Given I am the system
        When command "library:system-backup:run" is executed
        When I go to "/es/admin/events"
        Then the response status should be 200
        Then I see a text "Copia de seguridad del sistema fallida (mysqldump: command not found)"
        Then I do not see a text "failures: Array"
