(function($){
	function getCountryConfig(country) {
		country = (country || 'CL').toUpperCase();
		switch(country) {
			case 'CL':
				return {
					taxLabel: 'RUT (ej: 12.345.678-9)',
					placeholder: '12.345.678-9',
					boletaText: 'Boleta Electrónica (Consumidor Final)',
					facturaText: 'Factura Electrónica (Empresa)'
				};
			case 'PE':
				return {
					taxLabel: 'RUC / DNI (ej: 20123456789)',
					placeholder: 'RUC 11 dígitos o DNI 8 dígitos',
					boletaText: 'Boleta de Venta Electrónica',
					facturaText: 'Factura Electrónica (Empresa)'
				};
			case 'EC':
				return {
					taxLabel: 'RUC / Cédula (ej: 1790012345001)',
					placeholder: 'RUC 13 dígitos o Cédula 10 dígitos',
					boletaText: 'Consumidor Final / Nota de Venta',
					facturaText: 'Factura Electrónica (SRI)'
				};
			case 'PA':
				return {
					taxLabel: 'RUC / Cédula (ej: 155123456-2-2021 DV 55)',
					placeholder: 'RUC con DV o Cédula',
					boletaText: 'Consumidor Final',
					facturaText: 'Factura Electrónica (DGI)'
				};
			case 'VE':
				return {
					taxLabel: 'RIF / C.I. (ej: J-12345678-0)',
					placeholder: 'J-12345678-0 o V-12345678',
					boletaText: 'Factura a Consumidor Final',
					facturaText: 'Factura Fiscal (SENIAT)'
				};
			case 'DO':
				return {
					taxLabel: 'RNC / Cédula (ej: 101234567)',
					placeholder: 'RNC 9/11 dígitos o Cédula',
					boletaText: 'Factura de Consumo (e-CF)',
					facturaText: 'Factura de Crédito Fiscal (e-CF)'
				};
			case 'CO':
				return {
					taxLabel: 'NIT / Cédula (ej: 900.123.456-1)',
					placeholder: 'NIT con DV o C.C.',
					boletaText: 'Documento POS (Consumidor Final)',
					facturaText: 'Factura Electrónica (DIAN)'
				};
			default:
				return {
					taxLabel: 'Identificación Fiscal (Tax ID)',
					placeholder: 'ID Tributario',
					boletaText: 'Consumidor Final',
					facturaText: 'Factura Comercial'
				};
		}
	}

	function formatTaxId(val, country) {
		country = (country || 'CL').toUpperCase();
		if (country === 'CL') {
			var raw = val.replace(/[^0-9kK]/g, '').toUpperCase();
			if (raw.length <= 1) return raw;
			var cuerpo = raw.slice(0, -1);
			var dv = raw.slice(-1);
			var formato = '';
			while (cuerpo.length > 3) {
				formato = '.' + cuerpo.slice(-3) + formato;
				cuerpo = cuerpo.slice(0, -3);
			}
			return cuerpo + formato + '-' + dv;
		} else if (country === 'CO') {
			var num = val.replace(/\D/g, '');
			if (num.length <= 1) return num;
			if (num.length >= 7) {
				var body = num.slice(0, -1);
				var dv = num.slice(-1);
				var fmt = '';
				while (body.length > 3) {
					fmt = '.' + body.slice(-3) + fmt;
					body = body.slice(0, -3);
				}
				return body + fmt + '-' + dv;
			}
			return num;
		} else if (country === 'VE') {
			var clean = val.replace(/[^0-9a-zA-Z]/g, '').toUpperCase();
			if (clean.length > 0) {
				var prefix = clean.charAt(0);
				if (/^[VJEGPC]$/.test(prefix)) {
					var rest = clean.slice(1);
					if (rest.length > 1) {
						return prefix + '-' + rest.slice(0, -1) + '-' + rest.slice(-1);
					}
					return prefix + '-' + rest;
				}
			}
			return clean;
		}
		return val;
	}

	function ensureFiscalCardInDOM() {
		var $cards = $('.dale-fiscal-checkout-box');
		if ($cards.length > 1) {
			$cards.slice(1).remove();
		}

		if ($('#dale-fiscal-checkout-card').length === 0) {
			var html = '<div id="dale-fiscal-checkout-card" class="dale-fiscal-checkout-box" style="margin-bottom: 26px; padding: 24px; border: 1.5px solid #dce7e9; border-radius: 14px; background: #ffffff; box-shadow: 0 4px 16px rgba(10, 46, 68, 0.05);">' +
				'<h3 style="margin-top: 0; margin-bottom: 16px; font-size: 18px; color: #0a2e44; font-weight: 700;">📄 Datos de Facturación y Comprobante Tributario</h3>' +
				'<div class="dale-fiscal-fields-wrapper">' +
					'<p class="form-row form-row-wide" id="billing_document_type_field" style="margin-bottom: 16px;">' +
						'<label for="billing_document_type" style="display: block; margin-bottom: 6px; font-weight: 600; color: #1e293b;">¿Qué tipo de comprobante necesitas? <abbr class="required" style="color: #dc2626;">*</abbr></label>' +
						'<select name="billing_document_type" id="billing_document_type" class="select" style="width: 100%; height: 44px; padding: 6px 12px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; font-size: 15px;">' +
							'<option value="boleta">Boleta Electrónica (Consumidor Final)</option>' +
							'<option value="factura">Factura Electrónica (Empresa)</option>' +
						'</select>' +
					'</p>' +
					'<p class="form-row form-row-wide dale-tax-id-field" id="billing_tax_id_field" style="margin-bottom: 16px;">' +
						'<label for="billing_tax_id" style="display: block; margin-bottom: 6px; font-weight: 600; color: #1e293b;"><span id="dale-tax-label-text">Identificación Fiscal / RUT</span> <abbr class="required" style="color: #dc2626;">*</abbr></label>' +
						'<input type="text" class="input-text" name="billing_tax_id" id="billing_tax_id" placeholder="Ej: 12.345.678-9" required style="width: 100%; height: 44px; padding: 6px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 15px;" />' +
					'</p>' +
					'<div class="dale-factura-only" style="display: none; padding-top: 10px; border-top: 1px dashed #cbd5e1; margin-top: 14px;">' +
						'<p class="form-row form-row-wide" id="billing_legal_name_field" style="margin-bottom: 16px;">' +
							'<label for="billing_legal_name" style="display: block; margin-bottom: 6px; font-weight: 600; color: #1e293b;">Razón Social de la Empresa <abbr class="required" style="color: #dc2626;">*</abbr></label>' +
							'<input type="text" class="input-text" name="billing_legal_name" id="billing_legal_name" placeholder="Nombre legal de la empresa" style="width: 100%; height: 44px; padding: 6px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 15px;" />' +
						'</p>' +
						'<p class="form-row form-row-wide" id="billing_activity_giro_field" style="margin-bottom: 16px;">' +
							'<label for="billing_activity_giro" style="display: block; margin-bottom: 6px; font-weight: 600; color: #1e293b;">Giro Comercial / Actividad Económica <abbr class="required" style="color: #dc2626;">*</abbr></label>' +
							'<input type="text" class="input-text" name="billing_activity_giro" id="billing_activity_giro" placeholder="Ej: Venta de tecnología / Servicios profesionales" style="width: 100%; height: 44px; padding: 6px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 15px;" />' +
						'</p>' +
						'<div style="margin: 16px 0; padding: 14px; background: #f8fafc; border-radius: 8px; border: 1px solid #e2e8f0;">' +
							'<label style="display: flex; align-items: center; gap: 8px; font-weight: 600; color: #334155; cursor: pointer; margin-bottom: 0;">' +
								'<input type="checkbox" name="billing_same_as_shipping" id="billing_same_as_shipping" value="yes" checked="checked" style="width: 18px; height: 18px; margin: 0;" />' +
								'<span>La dirección tributaria/fiscal es la misma de contacto o despacho</span>' +
							'</label>' +
							'<div id="dale-custom-fiscal-address" style="display: none; margin-top: 14px;">' +
								'<p class="form-row form-row-wide" style="margin-bottom: 12px;">' +
									'<label for="billing_fiscal_address" style="display: block; margin-bottom: 4px; font-weight: 600; color: #1e293b; font-size: 13px;">Dirección Fiscal de la Empresa (Calle y Número) <abbr class="required" style="color: #dc2626;">*</abbr></label>' +
									'<input type="text" class="input-text" name="billing_fiscal_address" id="billing_fiscal_address" placeholder="Ej: Av. Providencia 1234, Of. 501" style="width: 100%; height: 40px; padding: 6px 12px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 14px;" />' +
								'</p>' +
								'<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">' +
									'<p class="form-row" style="margin-bottom: 0;">' +
										'<label for="billing_fiscal_city" style="display: block; margin-bottom: 4px; font-weight: 600; color: #1e293b; font-size: 13px;">Comuna / Ciudad Fiscal <abbr class="required" style="color: #dc2626;">*</abbr></label>' +
										'<input type="text" class="input-text" name="billing_fiscal_city" id="billing_fiscal_city" placeholder="Ciudad / Comuna" style="width: 100%; height: 40px; padding: 6px 12px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 14px;" />' +
									'</p>' +
									'<p class="form-row" style="margin-bottom: 0;">' +
										'<label for="billing_fiscal_state" style="display: block; margin-bottom: 4px; font-weight: 600; color: #1e293b; font-size: 13px;">Región / Provincia Fiscal</label>' +
										'<input type="text" class="input-text" name="billing_fiscal_state" id="billing_fiscal_state" placeholder="Región" style="width: 100%; height: 40px; padding: 6px 12px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 14px;" />' +
									'</p>' +
								'</div>' +
							'</div>' +
						'</div>' +
					'</div>' +
				'</div>' +
			'</div>';

			var $target = $('.woocommerce-billing-fields, .wc-block-checkout__billing-fields, .wc-block-components-address-form, form.checkout, #customer_details').first();
			if ($target.length) {
				$target.prepend(html);
			}
		}
	}

	function updateFiscalFields() {
		ensureFiscalCardInDOM();

		var docType = $('#billing_document_type').val() || 'boleta';
		var country = ($('#billing_country').val() || $('#shipping_country').val() || 'CL').toUpperCase();
		var cfg = getCountryConfig(country);

		$('#billing_document_type option[value="boleta"]').text(cfg.boletaText);
		$('#billing_document_type option[value="factura"]').text(cfg.facturaText);

		$('#dale-tax-label-text').text(cfg.taxLabel);
		$('label[for="billing_tax_id"]').html(cfg.taxLabel + ' <abbr class="required" style="color: #dc2626;" title="obligatorio">*</abbr>');
		$('#billing_tax_id').attr('placeholder', cfg.placeholder).prop('required', true);

		if (docType === 'factura') {
			$('.dale-factura-only').show(150);
			$('#billing_legal_name, #billing_activity_giro').prop('required', true);

			var sameAsShip = $('#billing_same_as_shipping').is(':checked');
			if (sameAsShip) {
				$('#dale-custom-fiscal-address').hide(150);
				$('#billing_fiscal_address, #billing_fiscal_city').prop('required', false);
			} else {
				$('#dale-custom-fiscal-address').show(150);
				$('#billing_fiscal_address, #billing_fiscal_city').prop('required', true);
			}
		} else {
			$('.dale-factura-only').hide(150);
			$('#billing_legal_name, #billing_activity_giro, #billing_fiscal_address, #billing_fiscal_city').prop('required', false);
		}
	}

	function syncFiscalDataToSession() {
		var data = {
			billing_document_type: $('#billing_document_type').val() || 'boleta',
			billing_tax_id: $('#billing_tax_id').val() || '',
			billing_legal_name: $('#billing_legal_name').val() || '',
			billing_activity_giro: $('#billing_activity_giro').val() || '',
			billing_same_as_shipping: $('#billing_same_as_shipping').is(':checked') ? 'yes' : 'no',
			billing_fiscal_address: $('#billing_fiscal_address').val() || '',
			billing_fiscal_city: $('#billing_fiscal_city').val() || '',
			billing_fiscal_state: $('#billing_fiscal_state').val() || ''
		};

		// Inyectar / sincronizar inputs ocultos en cualquier formulario de checkout activo
		$('form.checkout, form.wc-block-checkout__form, form[name="checkout"]').each(function(){
			var $form = $(this);
			$.each(data, function(k, v){
				var $inp = $form.find('input[name="' + k + '"]');
				if ($inp.length === 0) {
					$form.append('<input type="hidden" name="' + k + '" value="' + $('<div/>').text(v).html() + '" />');
				} else {
					$inp.val(v);
				}
			});
		});

		// Guardar en sesión de WooCommerce vía AJAX inmediato
		var cfg = window.daleEnterpriseConnect || {};
		if (!cfg.ajaxUrl || !cfg.nonce) {
			return;
		}
		$.ajax({
			url: cfg.ajaxUrl,
			type: 'POST',
			data: $.extend({ action: 'dale_save_fiscal_session', nonce: cfg.nonce }, data)
		});
	}

	$(document).ready(function(){
		updateFiscalFields();
		setTimeout(updateFiscalFields, 300);
		setTimeout(updateFiscalFields, 1000);

		$(document).on('change', '#billing_document_type, #billing_country, #shipping_country, #billing_same_as_shipping', function(){
			updateFiscalFields();
			syncFiscalDataToSession();
		});

		$(document).on('input blur', '#billing_tax_id', function(){
			var country = ($('#billing_country').val() || $('#shipping_country').val() || 'CL').toUpperCase();
			var formatted = formatTaxId($(this).val(), country);
			$(this).val(formatted);
			syncFiscalDataToSession();
		});

		$(document).on('input blur', '#billing_legal_name, #billing_activity_giro, #billing_fiscal_address, #billing_fiscal_city, #billing_fiscal_state', function(){
			syncFiscalDataToSession();
		});

		$(document.body).on('updated_checkout checkout_place_order', function(){
			updateFiscalFields();
			syncFiscalDataToSession();
		});
	});
})(jQuery);
