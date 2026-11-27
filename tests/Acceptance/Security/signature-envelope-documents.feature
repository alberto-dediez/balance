Feature:
    Signers download the signed document and its audit trail with their personal link

    Scenario: A valid download link shows the page and serves the files
        Given account "MyCompany" with id "mycompany" exists
        Given completed signature envelope with id "env-docs-1" and account "mycompany" and download token "env-docs-token-1" exists
        When I go to "/es/signing/documents/env-docs-token-1"
        Then the response status should be 200
        Then I see a text "Documento firmado por todas las partes"
        Then I see a text "Descargar documento de evidencias"
        When I go to "/es/signing/documents/env-docs-token-1/document"
        Then the response status should be 200
        When I go to "/es/signing/documents/env-docs-token-1/evidence"
        Then the response status should be 200

    Scenario: An unknown download link returns 404
        When I go to "/es/signing/documents/this-token-does-not-exist"
        Then the response status should be 404

    Scenario: An unknown file returns 404
        Given account "MyCompany" with id "mycompany" exists
        Given completed signature envelope with id "env-docs-2" and account "mycompany" and download token "env-docs-token-2" exists
        When I go to "/es/signing/documents/env-docs-token-2/unknown"
        Then the response status should be 404

    Scenario: The download page serves the timestamp of each signature
        Given account "MyCompany" with id "mycompany" exists
        Given completed signature envelope with id "env-docs-3" and account "mycompany" and download token "env-docs-token-3" and signature timestamps exists
        When I go to "/es/signing/documents/env-docs-token-3"
        Then the response status should be 200
        Then I see a text "Descargar sello de tiempo de la firma 1"
        Then I see a text "Descargar sello de tiempo de la firma 2"
        When I go to "/es/signing/documents/env-docs-token-3/timestamp-1"
        Then the response status should be 200
        When I go to "/es/signing/documents/env-docs-token-3/timestamp-2"
        Then the response status should be 200
        When I go to "/es/signing/documents/env-docs-token-3/timestamp-3"
        Then the response status should be 404

    Scenario: The timestamp of a signature that was not stamped returns 404
        Given account "MyCompany" with id "mycompany" exists
        Given completed signature envelope with id "env-docs-4" and account "mycompany" and download token "env-docs-token-4" exists
        When I go to "/es/signing/documents/env-docs-token-4/timestamp-1"
        Then the response status should be 404
