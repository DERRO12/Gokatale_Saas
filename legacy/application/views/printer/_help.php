<!-- How to connect a printer. Shown under the add and edit printer forms. -->
<div class="row justify-content-center">
    <div class="col-lg-8">
        <h3 class="text-center">How do you connect a printer?</h3>
        <div class="alert alert-warning">
            <div class="alert-body">
                <p><b>1. On a Windows computer or an Android phone or tablet (easiest).</b>
                    Install the Gokatale app from the <a href="<?php echo base_url('download'); ?>" target="_blank">download page</a> and choose the printer inside the app. Keep the printing choice here on "Browser Popup Print". Receipts<?php echo gk_is_retail() ? '' : ' and kitchen tickets'; ?> then print without a pop-up.</p>
                <p><b>2. In a web browser.</b>
                    Install the printer on the computer first, then keep the printing choice on "Browser Popup Print". Allow pop-ups for this site. The browser shows its print window for each receipt.</p>
                <p class="mb-0"><b>3. Direct print through a print server.</b>
                    Only for shops where our support team has already set up a print server program on a computer next to the printers. The IPv4 address is that computer's address.</p>
            </div>
        </div>
    </div>
</div>
