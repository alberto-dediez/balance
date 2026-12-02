Feature:
    Ability to download the documents of a signature envelope from admin

    Scenario: As admin I can download the document to sign
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-download-1" and account "mycompany" and 2 signers and token "env-download-token-1" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/env-download-1/document"
        Then the response status should be 200

    Scenario: The audit trail is not available until the request is completed
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-download-2" and account "mycompany" and 2 signers and token "env-download-token-2" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/env-download-2/audit-trail"
        Then the response status should be 404

    Scenario: As admin I can download the audit trail of a completed request
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "mycompany" exists
        Given completed signature envelope with id "env-download-3" and account "mycompany" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/env-download-3/audit-trail"
        Then the response status should be 200

    Scenario: As normal user I can't download documents
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given account "MyCompany" with id "mycompany" exists
        Given completed signature envelope with id "env-download-4" and account "mycompany" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/admin/signatures/env-download-4/audit-trail"
        Then the response status should be 403

    Scenario: As admin I can download the timestamp of each signature
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "mycompany" exists
        Given completed signature envelope with id "env-download-5" and account "mycompany" and download token "env-download-token-5" and signature timestamps exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/env-download-5"
        Then the response status should be 200
        Then I see a link to "/es/admin/signatures/env-download-5/signers/1/timestamp"
        Then I see a link to "/es/admin/signatures/env-download-5/signers/2/timestamp"
        When I go to "/es/admin/signatures/env-download-5/signers/1/timestamp"
        Then the response status should be 200
        When I go to "/es/admin/signatures/env-download-5/signers/2/timestamp"
        Then the response status should be 200

    Scenario: The timestamp of a signature is not available when it was not stamped
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "mycompany" exists
        Given completed signature envelope with id "env-download-6" and account "mycompany" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/env-download-6"
        Then the response status should be 200
        Then I do not see a link to "/es/admin/signatures/env-download-6/signers/1/timestamp"
        When I go to "/es/admin/signatures/env-download-6/signers/1/timestamp"
        Then the response status should be 404

    Scenario: As normal user I can't download the timestamp of a signature
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given account "MyCompany" with id "mycompany" exists
        Given completed signature envelope with id "env-download-7" and account "mycompany" and download token "env-download-token-7" and signature timestamps exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/admin/signatures/env-download-7/signers/1/timestamp"
        Then the response status should be 403
