<?php 

class ElectronicInvoice extends BaseTransactionalDocument
{
    
    protected function getDocumentType()
    {
        return 1; // Factura electrónica de venta
    }
    
    protected function insertMainRecord($data)
    {
        return $this->db->insert($this->$tableName, $data);
    }

    public function crear($datos)
    {
        return $this->process($datos);
    }
}