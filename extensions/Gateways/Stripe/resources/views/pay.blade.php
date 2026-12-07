<form id="payment-form" class="mt-2 text-white">
    <div id="error-message" class="hidden text-red-500 mb-2">

    </div>
    <div id="payment-element">

    </div>
    <button id="submit"
        class="mt-4 bg-secondary-500 text-white hover:bg-secondary py-2 px-4 rounded-md w-full bg-gradient-to-tr from-secondary via-50% via-20% via-secondary to-[#5573FD80] duration-300">
        Pay
    </button>
</form>
@script
<script>
    const initStripe = () => {
        const stripe = Stripe(@js($stripePublishableKey));

        const options = {
            clientSecret: @js($intent->client_secret),
            appearance: {
                theme: 'night'
            },
        };

        const paymentElementOptions = {
            layout: {
                type: 'accordion',
                defaultCollapsed: false,
                radios: false,
                spacedAccordionItems: true
            },
            defaultValues: {
                billingDetails: {
                    name: @js($invoice->user->name ?? auth()->user()?->name ?? ''),
                    email: @js($invoice->user->email ?? auth()->user()?->email ?? ''),
                }
            }
        };

        const elements = stripe.elements(options);
        const paymentElement = elements.create('payment', paymentElementOptions);
        paymentElement.mount('#payment-element');

        const form = document.getElementById('payment-form');

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            setLoading(true);

            const { error } = await stripe.confirmPayment({
                elements,
                confirmParams: {
                    return_url: @js(route('invoices.show', $invoice) . '?checkPayment=true'),
                },
            });

            if (error) {
                if (error.type === 'card_error' || error.type === 'validation_error') {
                    showMessage(error.message);
                } else {
                    showMessage('An unexpected error occurred.');
                }
            }

            setLoading(false);
        });

        function showMessage(messageText) {
            const messageContainer = document.querySelector('#error-message');

            messageContainer.classList.remove('hidden');
            messageContainer.textContent = messageText;

            setTimeout(function() {
                messageContainer.classList.add('hidden');
                messageContainer.textContent = '';
            }, 4000);
        }

        function setLoading(isLoading) {
            const submit = document.querySelector('#submit');
            if (isLoading) {
                submit.disabled = true;
                submit.classList.add('hidden');
            } else {
                submit.disabled = false;
                submit.classList.remove('hidden');
            }
        }

        $wire.on('invoice.payment.cancelled', () => {
            paymentElement.destroy();
        });
    };

    if (window.Stripe) {
        initStripe();
    } else {
        const script = document.createElement('script');
        script.src = 'https://js.stripe.com/v3/';
        script.async = true;
        script.onload = initStripe;
        document.body.appendChild(script);
    }
</script>
@endscript
