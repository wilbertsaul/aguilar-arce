<?php

namespace App\Services\Facturacion;

use App\Models\Comprobante;
use App\Models\Empresa;
use App\Support\NumeroALetras;
use DateTime;
use Greenter\Model\Client\Client as ClienteGreenter;
use Greenter\Model\Company\Address;
use Greenter\Model\Company\Company as EmisorGreenter;
use Greenter\Model\Sale\BaseSale;
use Greenter\Model\Sale\Cuota;
use Greenter\Model\Sale\FormaPagos\FormaPagoContado;
use Greenter\Model\Sale\FormaPagos\FormaPagoCredito;
use Greenter\Model\Sale\Invoice;
use Greenter\Model\Sale\Legend;
use Greenter\Model\Sale\Note;
use Greenter\Model\Sale\SaleDetail;
use RuntimeException;

/**
 * Comprobante guardado → documento Greenter (UBL 2.1). Portado de IziPay
 * (DocumentBuilder, CompanyBuilder, ClientBuilder) y ampliado con exonerado,
 * inafecto, unidades, crédito con cuotas y motivos de nota de crédito.
 */
class ComprobanteBuilder
{
    public const MAX_DESCRIPCION = 500;

    public function build(Comprobante $c): BaseSale
    {
        $c->loadMissing(['empresa', 'items', 'cuotas', 'afectado']);

        if ($c->items->isEmpty()) {
            throw new RuntimeException('El comprobante no tiene ítems.');
        }

        $doc = $c->tipo_doc === '07' ? new Note : new Invoice;
        $fecha = new DateTime($c->fecha_emision->format('Y-m-d').' 00:00:00');

        $doc->setUblVersion('2.1')
            ->setTipoDoc($c->tipo_doc)
            ->setSerie($c->serie)
            ->setCorrelativo((string) $c->numero)
            ->setFechaEmision($fecha)
            ->setCompany($this->emisor($c->empresa))
            ->setClient($this->cliente($c))
            ->setTipoMoneda($c->moneda)
            ->setDetails($this->detalles($c))
            ->setMtoOperGravadas($c->op_gravadas)
            ->setMtoOperExoneradas($c->op_exoneradas)
            ->setMtoOperInafectas($c->op_inafectas)
            ->setMtoIGV($c->igv)
            ->setTotalImpuestos($c->igv)
            ->setMtoImpVenta($c->total)
            ->setLegends([(new Legend)->setCode('1000')->setValue(NumeroALetras::importe($c->total, $c->moneda))]);

        $doc->setValorVenta(round($c->op_gravadas + $c->op_exoneradas + $c->op_inafectas, 2))
            ->setSubTotal($c->total);

        if ($doc instanceof Invoice) {
            $doc->setTipoOperacion('0101');

            if ($c->fecha_vencimiento) {
                $doc->setFecVencimiento(new DateTime($c->fecha_vencimiento->format('Y-m-d').' 00:00:00'));
            }
            if (filled($c->observacion)) {
                $doc->setObservacion($c->observacion);
            }
        }

        if ($c->forma_pago === 'credito' && $c->tipo_doc === '01') {
            $doc->setFormaPago(new FormaPagoCredito($c->total, $c->moneda));
            $doc->setCuotas($c->cuotas->map(fn ($q) => (new Cuota)
                ->setMoneda($c->moneda)
                ->setMonto((float) $q->monto)
                ->setFechaPago(new DateTime($q->fecha_pago->format('Y-m-d').' 00:00:00')))->all());
        } else {
            $doc->setFormaPago(new FormaPagoContado);
        }

        if ($doc instanceof Note) {
            $afectado = $c->afectado ?? throw new RuntimeException('La nota de crédito debe indicar el comprobante que modifica.');
            $doc->setTipDocAfectado($afectado->tipo_doc)
                ->setNumDocfectado($afectado->numeroCompleto())
                ->setCodMotivo((string) $c->motivo_codigo)
                ->setDesMotivo(mb_strtoupper((string) $c->motivo_descripcion));
        }

        return $doc;
    }

    public function emisor(Empresa $e): EmisorGreenter
    {
        if (! $e->tieneDomicilio()) {
            throw new RuntimeException('Falta el domicilio fiscal completo de la empresa.');
        }

        $dir = (new Address)
            ->setUbigueo($e->ubigeo)
            ->setDepartamento($e->departamento)
            ->setProvincia($e->provincia)
            ->setDistrito($e->distrito)
            ->setDireccion($e->direccion)
            ->setCodLocal($e->codigoEstablecimiento())
            ->setCodigoPais('PE');

        if (filled($e->urbanizacion)) {
            $dir->setUrbanizacion($e->urbanizacion);
        }

        $emisor = (new EmisorGreenter)
            ->setRuc($e->ruc)
            ->setRazonSocial($e->razon_social)
            ->setNombreComercial($e->nombre_comercial ?: $e->razon_social)
            ->setAddress($dir);

        if (filled($e->email)) {
            $emisor->setEmail($e->email);
        }
        if (filled($e->telefono)) {
            $emisor->setTelephone($e->telefono);
        }

        return $emisor;
    }

    private function cliente(Comprobante $c): ClienteGreenter
    {
        $cliente = (new ClienteGreenter)
            ->setTipoDoc($c->cli_tipo_doc)
            ->setNumDoc($c->cli_num_doc)
            ->setRznSocial($c->cli_nombre);

        if (filled($c->cli_direccion)) {
            $cliente->setAddress((new Address)->setCodigoPais('PE')->setDireccion($c->cli_direccion));
        }
        if (filled($c->cli_email)) {
            $cliente->setEmail($c->cli_email);
        }

        return $cliente;
    }

    /** @return list<SaleDetail> */
    private function detalles(Comprobante $c): array
    {
        $porcentaje = CalculoVenta::IGV * 100;

        return $c->items->map(function ($i) use ($porcentaje) {
            $gravado = $i->afectacion === '10';
            $descripcion = mb_substr(trim(preg_replace('/\s+/u', ' ', $i->descripcion) ?? ''), 0, self::MAX_DESCRIPCION);

            $d = (new SaleDetail)
                ->setUnidad($i->unidad)
                ->setCantidad($i->cantidad)
                ->setDescripcion($descripcion)
                ->setMtoValorUnitario($i->valor_unitario)
                ->setMtoPrecioUnitario($i->precio_unitario)
                ->setMtoBaseIgv($i->base)
                ->setPorcentajeIgv($gravado ? $porcentaje : 0)
                ->setIgv($i->igv)
                ->setTipAfeIgv($i->afectacion)
                ->setTotalImpuestos($i->igv)
                ->setMtoValorVenta($i->base);

            if (filled($i->codigo)) {
                $d->setCodProducto($i->codigo);
            }

            return $d;
        })->all();
    }
}
