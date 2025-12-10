<?php

class JSONBuilder
{
    private $config;
    private $data;
    private $companyData;
    
    public function __construct($config, $data)
    {
        $this->config = $config;
        $this->data = $data;
        $this->loadCompanyData();
    }
    
    public function build()
    {
        $json = [];
        
        // Datos transversales (todos los documentos)
        $json = array_merge($json, $this->buildTransversalData());
        
        // Datos de resolución
        $json['resolution'] = $this->buildResolution();
        
        // Datos del cliente
        $json['customer'] = $this->buildCustomer();
        
        // Líneas de factura
        $json['invoice_lines'] = $this->buildInvoiceLines();
        
        // Totales legales
        $json['legal_monetary_totals'] = $this->buildLegalTotals();
        
        // Datos específicos del tipo de documento
        $json = array_merge($json, $this->buildSpecificData());
        
        return $json;
    }
    
    private function buildTransversalData()
    {
        return [
            'type_document_id' => $this->getDocumentTypeId(),
            'date' => $this->data[$this->config['date_create']],
            'time' => date('H:i:s'),
            'due_date' => $this->calculateDueDate(),
            'number' => $this->data[$this->config['field_number']],
            'notes' => [
                ['text' => $this->data[$this->config['field_observation']]]
            ],
            'sync' => true,
            'send' => true
        ];
    }
    
    private function buildResolution()
    {
        $resolutionId = $this->data[$this->config['bill_resolution']];
        $sql = "SELECT * FROM electronic_billing.resolutions WHERE id = ?";
        $resolution = $this->db->query($sql, [$resolutionId]);
        
        $result = [
            'prefix' => $resolution['prefix']
        ];
        
        // Solo para FE y DS (no para DE)
        if ($this->requiresFullResolution()) {
            $result = array_merge($result, [
                'technical_key' => $resolution['technical_key'],
                'resolution' => $resolution['number_resolution'],
                'resolution_date' => $resolution['date_from'],
                'from' => $resolution['number_from'],
                'to' => $resolution['number_until'],
                'date_from' => $resolution['date_from'],
                'date_to' => $resolution['date_until']
            ]);
        } else {
            // Para DE solo prefix, resolution y next_consecutive
            $result['resolution'] = $resolution['number_resolution'];
            $result['next_consecutive'] = $result['prefix'] . $this->data[$this->config['field_number']];
        }
        
        return $result;
    }
    
    private function buildCustomer()
    {
        $personId = $this->data[$this->config['field_name_person']];
        $sql = "SELECT p.*, 
                       td.cod_dian as type_document_id,
                       cc.valor as municipality_id
                FROM tb_persona p
                LEFT JOIN tb_tipo_doc_identificacion td ON td.id_tipo_doc_identificacion = p.id_tipo_doc_identificacion
                LEFT JOIN tb_config_codigo_ciudad cc ON cc.id_ciudad = COALESCE(p.id_ciudad_residencia, p.id_ciudad_nacimiento)
                WHERE p.id_persona = ?";
        
        $person = $this->db->query($sql, [$personId]);
        
        $customer = [
            'identification_number' => $person['nro_identificacion'],
            'name' => trim($person['nombre'] . ' ' . $person['primer_apellido'] . ' ' . $person['segundo_apellido']),
            'phone' => $person['celular'] ?? '9999999999',
            'address' => $person['dir'] ?? 'N/A',
            'type_liability_id' => $person['id_tipo_responsabilidad'] ?? '29',
            'type_regime_id' => $person['id_tipo_regimen_contable'] ?? '2',
            'type_organization_id' => $person['type_document_id'] == 6 ? '1' : '2',
            'email' => $this->validateEmail($person['e_mail']),
            'municipality_id' => $person['municipality_id'],
            'type_document_identification_id' => $person['type_document_id']
        ];
        
        // Solo para FE y DE
        if ($this->requiresCustomerDV()) {
            if (!empty($person['digito_verificacion'])) {
                $customer['dv'] = $person['digito_verificacion'];
            }
        }
        
        return $customer;
    }
    
    private function buildInvoiceLines()
    {
        $lines = [];
        
        if ($this->config['bill_detail']) {
            // Tiene detalle - leer de tabla de detalle
            $lines = $this->buildDetailLines();
        } else {
            // No tiene detalle - línea única
            $lines[] = $this->buildSingleLine();
        }
        
        return $lines;
    }
    
    private function buildDetailLines()
    {
        $lines = [];
        // Implementar lógica de detalle según tabla
        return $lines;
    }
    
    private function buildSingleLine()
    {
        $line = [
            'unit_measure_id' => $this->config['unit_measure_id'],
            'invoiced_quantity' => $this->config['billd_quantity'],
            'billd_quantity' => $this->config['billd_quantity'],
            'line_extension_amount' => $this->data[$this->config['field_name_value']],
            'free_of_charge_indicator' => false,
            'description' => $this->data[$this->config['message']],
            'code' => $this->data[$this->config['code_document']],
            'type_item_identification_id' => 3,
            'price_amount' => $this->data[$this->config['field_name_value']],
            'base_quantity' => $this->config['billd_quantity']
        ];
        
        // Agregar impuestos si aplica
        if ($this->config['tax_applies']) {
            $line['tax_totals'] = $this->buildTaxes();
        }
        
        return $line;
    }
    
    private function buildLegalTotals()
    {
        $netValue = $this->calculateNetValue();
        $taxValue = $this->calculateTaxValue();
        
        return [
            'line_extension_amount' => $netValue,
            'tax_exclusive_amount' => $netValue,
            'tax_inclusive_amount' => $netValue + $taxValue,
            'allowance_total_amount' => '0.00',
            'charge_total_amount' => '0.00',
            'payable_amount' => $netValue + $taxValue
        ];
    }
    
    private function buildSpecificData()
    {
        $specific = [];
        
        // Para Documento Equivalente (DE)
        if ($this->isDocumentoEquivalente()) {
            $specific['dataTicket'] = $this->buildDataTicket();
            $specific['manufacturer'] = $this->buildManufacturer();
            $specific['dueDays'] = 0;
            $specific['payment_form'] = [
                'payment_form_id' => $this->data['payment_form_id']
            ];
        }
        
        // Para FE con forma de pago a crédito
        if ($this->isFacturaCredito()) {
            $specific['payment_forms'] = $this->buildPaymentForms();
        }
        
        return $specific;
    }
    
    private function buildDataTicket()
    {
        // Lógica específica para documento de transporte
        return [
            'transport_mode' => $this->data['transport_mode'] ?? 'Terrestre',
            'plaque' => $this->data['plaque'],
            'conveyance' => $this->data['conveyance'],
            'origin_place' => $this->data['origin_place'],
            'destination_place' => $this->data['destination_place']
        ];
    }
    
    private function validateEmail($email)
    {
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'notiene@gmail.com';
        }
        return $email;
    }
    
    private function loadCompanyData()
    {
        // Cargar datos de la empresa
        $sql = "SELECT * FROM tb_empresa_sistema WHERE principal = true";
        $this->companyData = $this->db->query($sql);
    }
    
    private function requiresFullResolution()
    {
        // FE y DS requieren toda la resolución, DE no
        return !$this->isDocumentoEquivalente();
    }
    
    private function requiresCustomerDV()
    {
        // Solo FE y DE requieren DV
        return true;
    }
    
    private function isDocumentoEquivalente()
    {
        return $this->config['bill_origin_id'] == 2; // Tiquetes
    }
    
    private function isFacturaCredito()
    {
        return $this->data['payment_form_id'] == '2';
    }
    
    // Métodos auxiliares
    private function getDocumentTypeId() { /* ... */ }
    private function calculateDueDate() { /* ... */ }
    private function calculateNetValue() { /* ... */ }
    private function calculateTaxValue() { /* ... */ }
    private function buildTaxes() { /* ... */ }
    private function buildPaymentForms() { /* ... */ }
    private function buildManufacturer() { /* ... */ }
}