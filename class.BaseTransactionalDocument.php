<?php

abstract class BaseTransactionalDocument
{
    protected $db;
    protected $tableName;
    protected $originData;
    protected $documentConfig;
    protected $transactionActive = false;
    
    public function __construct($db,$table)
    {
        $this->db = $db;
        $this->tableName = $table;
    }
   
    public function process($data)
    {
        try {
            // 1. Cargar configuración del origen
            $this->loadOriginConfig($data);
            
            // 2. Generar JSON para validación
            $jsonData = $this->buildJSON($data);
            
            // 3. Validar con API
            $validationResult = $this->validateWithAPI($jsonData);
            
            if (!$validationResult['success']) {
                return [
                    'status' => 'error',
                    'message' => 'Validación fallida',
                    'errors' => $validationResult['errors']
                ];
            }
            
            // 4. Iniciar transacción
            $this->db->beginTransaction();
            $this->transactionActive = true;
            
            // 5. Insertar registro principal (guía, factura, etc.)
            $recordId = $this->insertMainRecord($data);
            
            // 6. Insertar en fact_electronica.bill
            $billId = $this->insertBill($data, $recordId);
            
            // 7. Enviar a DIAN
            $dianResult = $this->sendToDIAN($jsonData, $billId);
            
            if (!$dianResult['success']) {
                $this->db->rollback();
                return [
                    'status' => 'error',
                    'message' => 'Error al enviar a DIAN',
                    'errors' => $dianResult['errors']
                ];
            }
            
            // 8. Commit si todo OK
            $this->db->commit();
            $this->transactionActive = false;
            
            return [
                'status' => 'ok',
                'record_id' => $recordId,
                'bill_id' => $billId,
                'dian_response' => $dianResult['data']
            ];
            
        } catch (Exception $e) {
            if ($this->transactionActive) {
                $this->db->rollback();
            }
            return [
                'status' => 'exception',
                'message' => $e->getMessage()
            ];
        }
    }
    
    // Métodos abstractos que cada documento debe implementar
    abstract protected function insertMainRecord($data);
    abstract protected function getDocumentType();
    
    // Métodos comunes con implementación base
    protected function loadOriginConfig($data)
    {
        $tableName = $this->getTableName();
        $sql = "SELECT * FROM fact_electronica.bill_sending_data 
                WHERE table_name = ?";
        $this->documentConfig = $this->db->query($sql, [$tableName]);
    }
    
    protected function buildJSON($data)
    {
        $builder = new JSONBuilder($this->documentConfig, $data);
        return $builder->build();
    }
    
    protected function validateWithAPI($jsonData)
    {
        $api = new ElectronicBillingAPI();
        return $api->validate($jsonData);
    }
    
    protected function sendToDIAN($jsonData, $billId)
    {
        $api = new ElectronicBillingAPI();
        return $api->sendToDIAN($jsonData, $billId);
    }
    
    protected function insertBill($data, $recordId)
    {
        // Lógica común para insertar en fact_electronica.bill
        $billData = $this->prepareBillData($data, $recordId);
        return $this->db->insert('fact_electronica.bill', $billData);
    }

    protected function getTableName(){
        return $this->tableName;
    }
    
    protected function prepareBillData($data, $recordId)
    {
        // Construir datos para fact_electronica.bill
        return [
            'specific_id' => $recordId,
            'bill_origin_id' => $this->documentConfig['bill_origin_id'],
            'person_id' => $data[$this->documentConfig['field_name_person']],
            'prefix' => $data[$this->documentConfig['bill_prefix']],
            'document_number' => $data[$this->documentConfig['bill_number']],
            // ... otros campos comunes
        ];
    }
}

?>