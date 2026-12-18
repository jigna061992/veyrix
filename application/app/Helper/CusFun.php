<?php

    if(!function_exists('formatdate')){
        function formatdate($date, $format){
           return date($format, strtotime($date));
        }
    }
    
    if(!function_exists('formatdecimal')){
        function formatdecimal($amount, $decimal){
           return number_format((float)$amount, $decimal, '.', '');
        }
    }


    if(!function_exists('obscureAddress')){
        function obscureAddress($address) {
            return substr($address, 0, 6) . '...' . substr($address, -4);
        }
    }

 
    