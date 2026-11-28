<?php

return [
    /*
     * Código que Odoo busca en POST /contracts.
     * Un nombre de SGGS solo se envía si esta tabla lo resuelve.
     * La comparación ignora mayúsculas, tildes y espacios repetidos.
     * No hay coincidencias parciales: CREDITO no equivale a CREDITO INTERNO.
     *
     * MASCOTA no está en el catálogo oficial entregado. Se conserva porque
     * el ejemplo del API ya lo usa. Sigue pendiente de confirmación.
     */
    'ramos' => [
        'ACCIDENTES PERSONALES' => 'ACC',
        'AGROPECUARIO' => 'AGR',
        'ASISTENCIA MEDICA' => 'AMI',
        'ASISTENCIA MÉDICA' => 'AMI',
        'ASISTENCIA MEDICA CORPORATIVA' => 'AMC',
        'ASISTENCIA MÉDICA CORPORATIVA' => 'AMC',
        'AVIACION' => 'AVI',
        'AVIACIÓN' => 'AVI',
        'BANCOS E INSTITUCIONES FINANCIERAS (BBB)' => 'BIF',
        'BBB' => 'BIF',
        'BUEN USO ANTICIPO' => 'BUA',
        'BUEN USO DE ANTICIPO' => 'BUA',
        'BUEN USO DE CARTA DE CREDITO' => 'BCC',
        'BUEN USO DE CARTA DE CRÉDITO' => 'BCC',
        'COLECTIVO VIDA' => 'VCO',
        'CREDITO A LAS EXPORTACIONES' => 'CRE',
        'CRÉDITO A LAS EXPORTACIONES' => 'CRE',
        'CREDITO INTERNO' => 'CRI',
        'CRÉDITO INTERNO' => 'CRI',
        'CUMPLIMIENTO DE CONTRATO' => 'CUC',
        'DINERO Y VALORES' => 'DVA',
        'EJECUCION DE OBRA Y BUENA CALIDAD DE MATERIALES' => 'EBC',
        'EJECUCIÓN DE OBRA Y BUENA CALIDAD DE MATERIALES' => 'EBC',
        'EQUIPO ELECTRONICO' => 'EQE',
        'EQUIPO ELETRONICO' => 'EQE',
        'EQUIPO ELETRÓNICO' => 'EQE',
        'EQUIPO Y MAQUINARIA DE CONTRATISTAS' => 'EMC',
        'FIDELIDAD' => 'FID',
        'GARANTIAS ADUANERAS' => 'GAA',
        'GARANTÍAS ADUANERAS' => 'GAA',
        'INCENDIO Y LINEAS ALIADAS' => 'INC',
        'INCENDIO Y LÍNEAS ALIADAS' => 'INC',
        'INDIVIDUAL VIDA' => 'VIN',
        'LUCRO CESANTE A CONSECUENCIA DE INCENDIO Y LINEAS ALIADAS' => 'LCS',
        'LUCRO CESANTE A CONSECUENCIA DE INCENDIO Y LÍNEAS ALIADAS' => 'LCS',
        'MARITIMO' => 'MAR',
        'MARÍTIMO' => 'MAR',
        'MASCOTA' => 'MASCOTA',
        'MONTAJE DE MAQUINARIA' => 'MOM',
        'MULTIRIESGO' => 'MUL',
        'OBRAS CIVILES TERMINADAS' => 'OCT',
        'OTRAS GARANTIAS' => 'OTG',
        'OTRAS GARANTÍAS' => 'OTG',
        'OTROS RIESGOS TECNICOS' => 'ORT',
        'OTROS RIESGOS TÉCNICOS' => 'ORT',
        'PERDIDA DE BENEFICIO POR ROTURA DE MAQUINARIA' => 'PRM',
        'PERDIDA DE BENEFICIOS POR ROTURA DE MAQUINARIA' => 'PRM',
        'PÉRDIDA DE BENEFICIOS POR ROTURA DE MAQUINARIA' => 'PRM',
        'PLAN DENTAL' => 'PDE',
        'RESPONSABILIDAD CIVIL' => 'REC',
        'RIESGOS ESPECIALES' => 'RIE',
        'ROBO' => 'ROB',
        'ROTURA DE MAQUINARIA' => 'ROM',
        'SEGURO DE VIAJES' => 'STI',
        'SERIEDAD DE OFERTA' => 'SEO',
        'TODO RIESGO PARA CONTRATISTAS' => 'TRC',
        'TODO RIESGO PETROLERO' => 'TRP',
        'TRANSPORTE' => 'TIN',
        'VEHICULOS' => 'VEH',
        'VEHÍCULOS' => 'VEH',
        'VIDA COLECTIVA' => 'VCO',
        'VIDA INDIVIDUAL' => 'VIN',
    ],

    /*
     * No reciben código hasta que Odoo confirme la equivalencia.
     * GARANTIA ADUANERA no se asimila a GARANTIAS ADUANERAS.
     * ASISTENCIA EN VIAJE no se asimila a SEGURO DE VIAJES.
     */
    'ramos_sin_confirmar' => [
        'DESGRAVAMEN',
        'VIDA DEUDORES',
        'MEDICINA PREPAGADA',
        'CREDITO',
        'CRÉDITO',
        'ASISTENCIA EN VIAJE',
        'GARANTIA ADUANERA',
        'GARANTÍA ADUANERA',
    ],

    'sucursales' => [
        'CUENCA',
        'QUITO',
        'GUAYAQUIL',
    ],
];
