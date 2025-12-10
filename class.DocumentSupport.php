<?php

class DocumentSupport extends BaseTransactionalDocument
{
    
    protected function getDocumentType()
    {
        return 12;
    }
    
    protected function insertMainRecord($data)
    {
        return $this->db->insert($this->tableName, $data);
    }
}