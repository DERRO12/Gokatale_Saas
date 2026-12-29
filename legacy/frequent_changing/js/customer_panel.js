$(function () {
    "use strict";

    /**
     * Full Screen
     */
    function toggleFullscreen(elem) {
        elem = elem || document.documentElement;
        if (
            !document.fullscreenElement &&
            !document.mozFullScreenElement &&
            !document.webkitFullscreenElement &&
            !document.msFullscreenElement
        ) {
            if (elem.requestFullscreen) {
                elem.requestFullscreen();
            } else if (elem.msRequestFullscreen) {
                elem.msRequestFullscreen();
            } else if (elem.mozRequestFullScreen) {
                elem.mozRequestFullScreen();
            } else if (elem.webkitRequestFullscreen) {
                elem.webkitRequestFullscreen(Element.ALLOW_KEYBOARD_INPUT);
            }
        } else {
            if (document.exitFullscreen) {
                document.exitFullscreen();
            } else if (document.msExitFullscreen) {
                document.msExitFullscreen();
            } else if (document.mozCancelFullScreen) {
                document.mozCancelFullScreen();
            } else if (document.webkitExitFullscreen) {
                document.webkitExitFullscreen();
            }
        }
    }

    $(document).on("click", "#fullscreen", function (e) {
        toggleFullscreen();
    });

    let last_shown = "", last_change = Date.now(), last_asked = 0, till_here = 0;
    function get_cart_data() {
        last_asked = Date.now();
        let base_url = $("#base_url").val();
        $.ajax({
            url: base_url + "customer-panel-data",
            method: "POST",
            dataType:'json',
            success: function (response) {
                let now_shown = JSON.stringify(response);
                if (now_shown !== last_shown) { last_shown = now_shown; last_change = Date.now(); }
                if(response){
                    if(response.items_html){
                        $("#items").html(response.items_html);
                    }else{
                        $("#items").empty();
                    }
                    if(Number(response.total_item)){
                        $("#total_item").html(response.total_item);
                    }else{
                        $("#total_item").html("0");
                    }
                    if((Number(response.total_item_1))){
                        $("#total_item_1").html(response.total_item_1);
                    }else{
                        $("#total_item_1").html("0");
                    }

                    if((response.total_sub_total)){
                        $("#total_sub_total").html(response.total_sub_total);
                    }else{
                        $("#total_sub_total").html("0.00");
                    }
                    if((response.total_discount)){
                        $("#total_discount").html(response.total_discount);
                    }else{
                        $("#total_discount").html("0.00");
                    }
                    if((response.total_tax)){
                        $("#total_tax").html(response.total_tax);
                    }else{
                        $("#total_tax").html("0.00");
                    }
                    if((response.total_charge)){
                        $("#total_charge").html(response.total_charge);
                    }else{
                        $("#total_charge").html("0.00");
                    }
                    if((response.total_payable)){
                        $("#total_payable").html(response.total_payable);
                    }else{
                        $("#total_payable").html("0.00");
                    }
                    if((response.total_tips)){
                        $("#total_tips").html(response.total_tips);
                    }else{
                        $("#total_tips").html("0.00");
                    }

                }else{
                    $("#items").empty();
                    $("#total_item").html("0");
                    $("#total_item_1").html("0");
                    $("#total_sub_total").html("0.00");
                    $("#total_discount").html("0.00");
                    $("#total_tax").html("0.00");
                    $("#total_charge").html("0.00");
                    $("#total_payable").html("0.00");
                }
            }
        });
    }

    // A till in the same browser says when its cart changed, so this screen follows at once and hardly has to ask.
    // On another device it asks every 2 seconds while the cart is moving, and less often when nobody is served.
    let channel = window.BroadcastChannel ? new BroadcastChannel("gk-customer-screen") : null;
    if (channel) {
        channel.onmessage = function (e) {
            if (e.data === "till") channel.postMessage("screen");
            if (e.data === "cart") { till_here = Date.now(); get_cart_data(); }
        };
        channel.postMessage("screen");
        setInterval(function () { channel.postMessage("screen"); }, 20000);
    }
    setInterval(function(){
        let quiet = Date.now() - last_change;
        let wait = Date.now() - till_here < 3600000 ? 30000 : (quiet < 120000 ? 2000 : (quiet < 900000 ? 5000 : 15000));
        if (Date.now() - last_asked >= wait - 100) get_cart_data();
    }, 1000);
    get_cart_data();

});


