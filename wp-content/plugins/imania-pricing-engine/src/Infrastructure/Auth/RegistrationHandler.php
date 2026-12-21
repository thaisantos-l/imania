<?php

namespace Imania\PricingEngine\Infrastructure\Auth;

use Imania\PricingEngine\Domain\Customer\CustomerTypeResolver;
use Imania\PricingEngine\Domain\Customer\DocumentRepository;
use Imania\PricingEngine\Domain\Customer\DocumentValidator;
use Imania\PricingEngine\Support\MetaKeys;
use Imania\PricingEngine\Domain\Customer\PurchaseChannelResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RegistrationHandler {

	/**
	 * @var CustomerTypeResolver
	 */
	private $type_resolver;

	/**
	 * @var DocumentValidator
	 */
	private $document_validator;

	/**
	 * @var DocumentRepository
	 */
	private $document_repository;

	public function __construct( CustomerTypeResolver $type_resolver, DocumentValidator $document_validator, DocumentRepository $document_repository ) {
		$this->type_resolver      = $type_resolver;
		$this->document_validator = $document_validator;
		$this->document_repository = $document_repository;
	}

	public function register() {
		add_action( 'woocommerce_register_form_start', array( $this, 'render_fields' ) );
		add_filter( 'woocommerce_registration_errors', array( $this, 'validate_registration' ), 10, 3 );
		add_action( 'woocommerce_created_customer', array( $this, 'save_customer_meta' ) );
	}

	public static function posted_channel() {
		return isset( $_POST['purchase_channel'] ) && is_string( $_POST['purchase_channel'] ) ? sanitize_key( wp_unslash( $_POST['purchase_channel'] ) ) : '';
	}

	public static function render_channel_field() {
		$selected = self::posted_channel();
		?>
		<div class="imania-purchase-channel form-row form-row-wide" data-imania-channel-field>
			<label for="imania-purchase-channel"><?php esc_html_e( 'Como você vai comprar?', 'imania-pricing-engine' ); ?> *</label>
			<select id="imania-purchase-channel" name="purchase_channel" required aria-describedby="imania-wholesale-terms">
				<option value=""><?php esc_html_e( 'Selecione Varejo ou Atacado', 'imania-pricing-engine' ); ?></option>
				<option value="varejo" <?php selected( $selected, 'varejo' ); ?>><?php esc_html_e( 'Varejo', 'imania-pricing-engine' ); ?></option>
				<option value="atacado" <?php selected( $selected, 'atacado' ); ?>><?php esc_html_e( 'Atacado', 'imania-pricing-engine' ); ?></option>
			</select>
			<p id="imania-wholesale-terms" data-imania-wholesale-terms aria-live="polite">
				<?php echo wp_kses_post( sprintf( __( 'No atacado: pedido mínimo obrigatório de %s em produtos, após descontos e sem frete.', 'imania-pricing-engine' ), wc_price( get_option( MetaKeys::OPTION_ATACADO_MINIMUM, 500 ) ) ) ); ?>
				<?php echo esc_html( sprintf( __( 'Mínimo de %d unidades por produto.', 'imania-pricing-engine' ), max( 1, (int) get_option( MetaKeys::OPTION_ATACADO_MIN_UNITS, 3 ) ) ) ); ?>
			</p>
		</div>
		<?php
	}

	public function render_fields() {
		$customer_type = isset( $_POST['imania_customer_type'] ) ? sanitize_text_field( wp_unslash( $_POST['imania_customer_type'] ) ) : '';
		$document      = isset( $_POST['imania_document'] ) ? sanitize_text_field( wp_unslash( $_POST['imania_document'] ) ) : '';

		wp_nonce_field( 'imania_register_customer', 'imania_register_nonce' );
		self::render_channel_field();
		?>
		<p class="form-row form-row-wide">
			<label for="imania_customer_type"><?php esc_html_e( 'Tipo de cliente', 'imania-pricing-engine' ); ?>&nbsp;<span class="required">*</span></label>
			<select name="imania_customer_type" id="imania_customer_type" required>
				<option value=""><?php esc_html_e( 'Selecione', 'imania-pricing-engine' ); ?></option>
				<option value="pf" <?php selected( 'pf', $customer_type ); ?>><?php esc_html_e( 'Pessoa Fisica (PF)', 'imania-pricing-engine' ); ?></option>
				<option value="pj" <?php selected( 'pj', $customer_type ); ?>><?php esc_html_e( 'Pessoa Juridica (PJ)', 'imania-pricing-engine' ); ?></option>
			</select>
		</p>
		<p class="form-row form-row-wide">
			<label for="imania_document"><?php esc_html_e( 'CPF ou CNPJ', 'imania-pricing-engine' ); ?>&nbsp;<span class="required">*</span></label>
			<input type="text" class="input-text" name="imania_document" id="imania_document" value="<?php echo esc_attr( $document ); ?>" required />
		</p>
		<?php
	}

	/**
	 * @param \WP_Error $errors Existing errors.
	 * @param string    $username Username.
	 * @param string    $email Email.
	 *
	 * @return \WP_Error
	 */
	public function validate_registration( $errors, $username = '', $email = '' ) {
		$nonce = isset( $_POST['imania_register_nonce' ] ) ? sanitize_text_field( wp_unslash( $_POST['imania_register_nonce'] ) ) : '';
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'imania_register_customer' ) ) {
			$errors->add( 'imania_nonce_error', esc_html__( 'Falha de seguranca no cadastro. Atualize a pagina e tente novamente.', 'imania-pricing-engine' ) );
			return $errors;
		}

		$customer_type = isset( $_POST['imania_customer_type'] ) ? sanitize_text_field( wp_unslash( $_POST['imania_customer_type'] ) ) : '';
		if ( ! $this->type_resolver->is_valid( $customer_type ) ) {
			$errors->add( 'imania_customer_type_error', esc_html__( 'Selecione se a conta e PF ou PJ.', 'imania-pricing-engine' ) );
			return $errors;
		}

		if ( ! ( new PurchaseChannelResolver() )->is_valid( self::posted_channel() ) ) {
			$errors->add( 'imania_channel_error', __( 'Escolha Varejo ou Atacado.', 'imania-pricing-engine' ) );
		}

		$document_raw = isset( $_POST['imania_document'] ) ? sanitize_text_field( wp_unslash( $_POST['imania_document'] ) ) : '';
		$document     = $this->document_validator->normalize( $document_raw );

		if ( CustomerTypeResolver::PF === $customer_type && ! $this->document_validator->is_valid_cpf( $document ) ) {
			$errors->add( 'imania_cpf_error', esc_html__( 'CPF invalido.', 'imania-pricing-engine' ) );
			return $errors;
		}

		if ( CustomerTypeResolver::PJ === $customer_type && ! $this->document_validator->is_valid_cnpj( $document ) ) {
			$errors->add( 'imania_cnpj_error', esc_html__( 'CNPJ invalido.', 'imania-pricing-engine' ) );
			return $errors;
		}

		if ( $this->document_repository->exists_for_another_user( $document ) ) {
			$errors->add( 'imania_document_duplicated', esc_html__( 'Este documento ja esta vinculado a outra conta.', 'imania-pricing-engine' ) );
		}

		return $errors;
	}

	/**
	 * @param int $customer_id New user id.
	 */
	public function save_customer_meta( $customer_id ) {
		if ( empty( $customer_id ) ) {
			return;
		}

		$nonce = isset( $_POST['imania_register_nonce'] ) && is_string( $_POST['imania_register_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['imania_register_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'imania_register_customer' ) ) {
			return;
		}

		$customer_type = isset( $_POST['imania_customer_type'] ) ? sanitize_text_field( wp_unslash( $_POST['imania_customer_type'] ) ) : '';
		$document_raw  = isset( $_POST['imania_document'] ) ? sanitize_text_field( wp_unslash( $_POST['imania_document'] ) ) : '';
		$document      = $this->document_validator->normalize( $document_raw );

		if ( ! $this->type_resolver->is_valid( $customer_type ) || '' === $document ) {
			return;
		}

		if ( ( new PurchaseChannelResolver() )->is_valid( self::posted_channel() ) ) {
			update_user_meta( $customer_id, MetaKeys::PURCHASE_CHANNEL, self::posted_channel() );
		}
		update_user_meta( $customer_id, MetaKeys::CUSTOMER_TYPE, $customer_type );
		update_user_meta( $customer_id, MetaKeys::DOCUMENT_NUMBER, $document );
		update_user_meta( $customer_id, MetaKeys::DOCUMENT_TYPE, CustomerTypeResolver::PF === $customer_type ? 'cpf' : 'cnpj' );

		if ( CustomerTypeResolver::PF === $customer_type ) {
			update_user_meta( $customer_id, 'billing_persontype', '1' );
			update_user_meta( $customer_id, 'billing_cpf', $document );
			$target_role = 'customer_pf';
		} else {
			update_user_meta( $customer_id, 'billing_persontype', '2' );
			update_user_meta( $customer_id, 'billing_cnpj', $document );
			$target_role = 'customer_pj';
		}

		$user = get_userdata( $customer_id );
		if ( $user instanceof \WP_User ) {
			$user->set_role( $target_role );
		}
	}
}
