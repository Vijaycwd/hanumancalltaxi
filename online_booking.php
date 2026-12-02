<?php
//if(isset($_POST['submit']))
//{
    $name  = $_POST['name'];
    $mobile = $_POST['mobile'];
    $pickupDate = $_POST['pickupDate'];
    $pickupLocation = $_POST['pickupLocation'];
    $dropLocation = $_POST['dropLocation'];
    $passengers = $_POST['passengers'];
    $carname = $_POST['carname'];
    $subject = 'New Online Booking Message Form Hanuman Call Taxi Website';
      $message .= "<table width='500' border='1' cellpadding='0' cellspacing='0' bordercolor='#CCCCCC'>
  <tr>
     <td>
        <table width='500' border='0' cellspacing='0' cellpadding='8'>
           <tr>
              <td colspan='2' bgcolor='#CDD9F5'><strong>New Online Booking Enquiry Form</strong></td>
           </tr>
           <tr>
              <td width='168' bgcolor='#FFFFEC'><strong>Name:</strong></td>
              <td width='290' bgcolor='#FFFFEC'> ".$name."</td>
           </tr>
           <tr>
              <td bgcolor='#FFFFDD'><strong>Mobile:</strong></td>
              <td bgcolor='#FFFFDD'>".$mobile."</td>
           </tr>
           <tr>
              <td bgcolor='#FFFFEC'><strong>Pickup Date: </strong></td>
              <td bgcolor='#FFFFEC'>".$pickupDate."</td>
           </tr>
           <tr>
              <td bgcolor='#FFFFEC'><strong>Pickup Location: </strong></td>
              <td bgcolor='#FFFFEC'>".$pickupLocation."</td>
           </tr>
           <tr>
              <td bgcolor='#FFFFEC'><strong>Drop Location: </strong></td>
              <td bgcolor='#FFFFEC'>".$dropLocation."</td>
           </tr>
           <tr>
              <td bgcolor='#FFFFEC'><strong>Number of Passengers: </strong></td>
              <td bgcolor='#FFFFEC'>".$passengers."</td>
           </tr>
           <tr>
              <td bgcolor='#FFFFEC'><strong>Car Name: </strong></td>
              <td bgcolor='#FFFFEC'>".$carname."</td>
           </tr>
        </table>
     </td>
  </tr>
</table>";
   $to = 'info@hanumancalltaxi.com';
   $headers = "MIME-Version: 1.0" . "\r\n";
   $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
   $headers .= 'From: <info@hanumancalltaxi.com>' . "\r\n";
   $send = mail($to,$subject,$message,$headers);
   if (($send)){
      echo '<script>window.alert("Thank you Message Sent Successfully, We Will reach you soon");window.location.href="index.html";</script>';
   }else{
      echo '<script>window.alert("Unsuccessful Please Try Again");window.location.href="index.html";</script>';
   }
?>