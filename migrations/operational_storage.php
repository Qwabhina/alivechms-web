<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
// Run before opening the seed or permissions transaction. DDL commits in MariaDB.
$db->exec("CREATE TABLE IF NOT EXISTS document_content (
    DocumentID INT PRIMARY KEY,
    Visibility ENUM('Private','Branch','Church') NOT NULL DEFAULT 'Private',
    OriginalName VARCHAR(200) NOT NULL,
    Content MEDIUMBLOB NOT NULL,
    FOREIGN KEY (DocumentID) REFERENCES document(DocumentID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->exec("CREATE TABLE IF NOT EXISTS operational_archive (
    ModuleName VARCHAR(40) NOT NULL, RecordID INT NOT NULL, ArchivedAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (ModuleName,RecordID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
