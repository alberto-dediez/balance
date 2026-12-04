Feature:
    The system backup restores the missing files and extracts its encrypted files

    Scenario: Restoring brings back a file removed from the disk
        Given file "signatures/behat/signed.pdf" with content "signed document" exists in the uploads directory
        Given I am the system
        When command "library:system-backup:run" is executed
        Given file "signatures/behat/signed.pdf" with content "changed" exists in the uploads directory
        When command "library:system-backup:restore-files" is executed with argument "--overwrite:1 --path:var/"
        Then Is Executed Successfully
        Then file "signatures/behat/signed.pdf" exists in the uploads directory with content "signed document"

    Scenario: A dry run does not write anything
        Given file "signatures/behat/signed.pdf" with content "signed document" exists in the uploads directory
        Given I am the system
        When command "library:system-backup:run" is executed
        Given file "signatures/behat/signed.pdf" with content "changed" exists in the uploads directory
        When command "library:system-backup:restore-files" is executed with argument "--overwrite:1 --dry-run:1"
        Then Is Executed Successfully
        Then I want to see "Dry run" in command output
        Then file "signatures/behat/signed.pdf" exists in the uploads directory with content "changed"

    Scenario: Extracting the latest database dump
        Given I am the system
        When command "library:system-backup:run" is executed
        When command "library:system-backup:extract" is executed with argument "--output:/tmp/behat-system-backup{token}-dump.sql.gz"
        Then Is Executed Successfully
        Then I want to see "descifrado en /tmp/behat-system-backup{token}-dump.sql.gz" in command output

    Scenario: Decrypting a file downloaded by hand with the storage unavailable
        Given I am the system
        When command "library:system-backup:run" is executed
        Given the latest system backup dump is downloaded to "/tmp/behat-system-backup{token}-downloaded.enc"
        Given the system backup storage is unavailable
        When command "library:system-backup:extract" is executed with argument "--input:/tmp/behat-system-backup{token}-downloaded.enc --output:/tmp/behat-system-backup{token}-decrypted.sql.gz"
        Then Is Executed Successfully
        Then I want to see "descifrado en /tmp/behat-system-backup{token}-decrypted.sql.gz" in command output

    Scenario: The path and input options cannot be used together
        Given I am the system
        When command "library:system-backup:extract" is executed with argument "--path:test/a.enc --input:/tmp/behat-system-backup{token}-a.enc --output:/tmp/behat-system-backup{token}-out"
        Then I expect status code 1
        Then I want to see "no se pueden usar a la vez" in command output
