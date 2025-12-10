<?php
class NoteCredit extends BaseTransactionalDocument
{
   
    protected function getDocumentType()
    {
        return 5; // Nota crédito
    }
    
    protected function insertMainRecord($data)
    {
        return $this->db->insert($this->getTableName(), $data);
    }
}